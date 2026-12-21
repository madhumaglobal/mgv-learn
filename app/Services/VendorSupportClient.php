<?php

namespace App\Services;

use App\Exceptions\VendorSupportException;
use CodeIgniter\HTTP\CURLRequest;
use Config\MgOne;
use Config\MGV;
use Config\Services;
use Throwable;

/**
 * HTTP client for Madhuma Global portal login and support tickets.
 */
class VendorSupportClient
{
    private ?bool $usesCentralWorkspace = null;

    public function __construct(
        private readonly ?MgOne $mgOne = null,
        private readonly ?MGV $mgv = null,
        private readonly ?CURLRequest $http = null,
    ) {
    }

    private function mgOne(): MgOne
    {
        return $this->mgOne ?? config(MgOne::class);
    }

    private function mgv(): MGV
    {
        return $this->mgv ?? config(MGV::class);
    }

    private function http(): CURLRequest
    {
        return $this->http ?? Services::curlrequest([
            'timeout'     => $this->mgOne()->timeout,
            'http_errors' => false,
        ]);
    }

    public function vendorSiteUrl(): string
    {
        $url = $this->mgv()->vendorUrl !== '' ? $this->mgv()->vendorUrl : 'https://madhumaglobal.com';

        return rtrim($url, '/');
    }

    public function portalLoginUrl(): string
    {
        return $this->vendorSiteUrl() . ($this->usesCentralWorkspace() ? '/login' : '/portal/login');
    }

    public function portalTicketsUrl(): string
    {
        return $this->vendorSiteUrl() . ($this->usesCentralWorkspace() ? '/central/tickets' : '/portal/tickets');
    }

    public function connectUrl(string $returnUrl, string $state, string $siteName): string
    {
        return $this->vendorSiteUrl() . '/central/connect?' . http_build_query([
            'return'  => $returnUrl,
            'state'   => $state,
            'site'    => $siteName,
            'product' => 'mgv-learn',
        ]);
    }

    /**
     * Live madhumaglobal.com currently serves the customer workspace at /portal.
     * After MG One is updated, /central is available and /login is the customer sign-in.
     */
    public function usesCentralWorkspace(): bool
    {
        if ($this->usesCentralWorkspace !== null) {
            return $this->usesCentralWorkspace;
        }

        if (ENVIRONMENT === 'testing') {
            return $this->usesCentralWorkspace = true;
        }

        try {
            $response = $this->http()->get($this->vendorSiteUrl() . '/central', [
                'headers'         => ['Accept' => 'text/html'],
                'http_errors'     => false,
                'allow_redirects' => false,
            ]);
            $this->usesCentralWorkspace = $response->getStatusCode() !== 404;
        } catch (Throwable) {
            $this->usesCentralWorkspace = true;
        }

        return $this->usesCentralWorkspace;
    }

    /**
     * True when Madhuma Global accepts portal account tokens for Support tickets.
     */
    public function portalApiReady(): bool
    {
        try {
            $this->request('GET', '/portal/tickets');

            return true;
        } catch (VendorSupportException $e) {
            return $e->httpStatus() === 401;
        }
    }

    /**
     * @return array{token: string, user: array{id: string, name: string, email: string|null}}
     *
     * @throws VendorSupportException
     */
    public function login(string $email, string $password, string $deviceName = 'MGV Learn'): array
    {
        $payload = $this->request('POST', '/portal/login', [
            'email'       => $email,
            'password'    => $password,
            'device_name' => $deviceName,
        ]);

        return $this->sessionFromPayload($payload);
    }

    /**
     * @return array{token: string, user: array{id: string, name: string, email: string|null}}
     *
     * @throws VendorSupportException
     */
    public function exchangeConnectCode(string $code, string $deviceName = 'MGV Learn'): array
    {
        $payload = $this->request('POST', '/portal/connect', [
            'code'        => $code,
            'device_name' => $deviceName,
        ]);

        return $this->sessionFromPayload($payload);
    }

    /**
     * @return array{id: string, name: string, email: string|null}
     *
     * @throws VendorSupportException
     */
    public function me(string $token): array
    {
        $payload = $this->request('GET', '/portal/me', [], $token);
        $user    = is_array($payload['data'] ?? null) ? $payload['data'] : $payload;

        return $this->normalizeUser($user);
    }

    /**
     * @throws VendorSupportException
     */
    public function logout(string $token): void
    {
        try {
            $this->request('POST', '/portal/logout', [], $token);
        } catch (VendorSupportException $e) {
            if (! $e->isUnauthorized()) {
                throw $e;
            }
        }
    }

    /**
     * @return list<array<string, mixed>>
     *
     * @throws VendorSupportException
     */
    public function tickets(string $token): array
    {
        $payload = $this->request('GET', '/portal/tickets', [], $token);
        $rows    = $payload['data'] ?? [];

        if (! is_array($rows)) {
            throw new VendorSupportException('Madhuma Global returned an unexpected ticket list.');
        }

        return array_values(array_filter($rows, static fn ($row): bool => is_array($row)));
    }

    /**
     * @return array<string, mixed>
     *
     * @throws VendorSupportException
     */
    public function ticket(string $token, string $ticketId): array
    {
        $payload = $this->request('GET', '/portal/tickets/' . rawurlencode($ticketId), [], $token);
        $ticket  = is_array($payload['data'] ?? null) ? $payload['data'] : $payload;

        if (! is_array($ticket) || ($ticket['id'] ?? '') === '') {
            throw new VendorSupportException('That ticket could not be loaded.');
        }

        return $ticket;
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     *
     * @throws VendorSupportException
     */
    public function createTicket(string $token, array $data): array
    {
        $payload = $this->request('POST', '/portal/tickets', $data, $token);
        $ticket  = is_array($payload['data'] ?? null) ? $payload['data'] : $payload;

        if (! is_array($ticket) || ($ticket['id'] ?? '') === '') {
            throw new VendorSupportException('The ticket was created, but Madhuma Global did not return it.');
        }

        return $ticket;
    }

    /**
     * @return array<string, mixed>
     *
     * @throws VendorSupportException
     */
    public function reply(string $token, string $ticketId, string $body): array
    {
        $payload = $this->request('POST', '/portal/tickets/' . rawurlencode($ticketId) . '/reply', [
            'body' => $body,
        ], $token);
        $ticket = is_array($payload['data'] ?? null) ? $payload['data'] : $payload;

        if (! is_array($ticket) || ($ticket['id'] ?? '') === '') {
            throw new VendorSupportException('The reply was sent, but the ticket could not be reloaded.');
        }

        return $ticket;
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array{token: string, user: array{id: string, name: string, email: string|null}}
     *
     * @throws VendorSupportException
     */
    private function sessionFromPayload(array $payload): array
    {
        $data  = is_array($payload['data'] ?? null) ? $payload['data'] : $payload;
        $token = isset($data['token']) && is_string($data['token']) ? $data['token'] : '';
        $user  = is_array($data['user'] ?? null) ? $data['user'] : [];

        if ($token === '') {
            throw new VendorSupportException('Madhuma Global did not return a sign-in token.');
        }

        return [
            'token' => $token,
            'user'  => $this->normalizeUser($user),
        ];
    }

    /**
     * @param array<string, mixed> $user
     *
     * @return array{id: string, name: string, email: string|null}
     */
    private function normalizeUser(array $user): array
    {
        return [
            'id'    => isset($user['id']) && is_string($user['id']) ? $user['id'] : '',
            'name'  => isset($user['name']) && is_string($user['name']) ? $user['name'] : 'Madhuma Global account',
            'email' => isset($user['email']) && is_string($user['email']) ? $user['email'] : null,
        ];
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return array<string, mixed>
     *
     * @throws VendorSupportException
     */
    private function request(string $method, string $path, array $body = [], ?string $token = null): array
    {
        $base = rtrim($this->mgOne()->baseUrl, '/');

        if ($base === '') {
            throw new VendorSupportException('The Madhuma Global API URL is not configured.');
        }

        $url = $base . '/' . ltrim($path, '/');

        try {
            $headers = [
                'Accept'     => 'application/json',
                'User-Agent' => 'MGV-Learn-Support/' . $this->mgv()->version,
            ];

            if ($token !== null && $token !== '') {
                $headers['Authorization'] = 'Bearer ' . $token;
            }

            $options = ['headers' => $headers];

            if ($method === 'GET') {
                $response = $this->http()->get($url, $options);
            } else {
                $headers['Content-Type'] = 'application/json';
                $options['headers']      = $headers;
                $options['json']         = $body;
                $response                = $this->http()->request($method, $url, $options);
            }
        } catch (Throwable $e) {
            throw new VendorSupportException('Madhuma Global could not be reached. Please try again.', 0, $e);
        }

        $status  = $response->getStatusCode();
        $decoded = json_decode((string) $response->getBody(), true);

        if ($status >= 400) {
            throw new VendorSupportException($this->errorMessage($decoded, $status), $status);
        }

        if (! is_array($decoded)) {
            throw new VendorSupportException('Madhuma Global returned an invalid response.', $status);
        }

        return $decoded;
    }

    private function errorMessage(mixed $decoded, int $status): string
    {
        if (is_array($decoded)) {
            $error = $decoded['error'] ?? null;
            if (is_array($error) && isset($error['message']) && is_string($error['message']) && $error['message'] !== '') {
                $details = $error['details']['errors'] ?? null;
                if (is_array($details)) {
                    foreach ($details as $messages) {
                        if (is_array($messages) && isset($messages[0]) && is_string($messages[0]) && $messages[0] !== '') {
                            return $messages[0];
                        }
                    }
                }

                return $error['message'];
            }

            if (isset($decoded['message']) && is_string($decoded['message']) && $decoded['message'] !== '') {
                return $decoded['message'];
            }
        }

        return match ($status) {
            401     => 'Sign in with your Madhuma Global account to continue.',
            404     => 'Madhuma Global account tickets are not available from this site yet.',
            429     => 'Too many attempts. Please try again later.',
            default => 'The Madhuma Global request failed (' . $status . ').',
        };
    }
}

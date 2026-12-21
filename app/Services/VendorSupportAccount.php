<?php

namespace App\Services;

use App\Exceptions\VendorSupportException;
use CodeIgniter\Session\Session;

/**
 * Madhuma Global portal session used by Admin → Support.
 */
class VendorSupportAccount
{
    public const SESSION_TOKEN = 'vendorPortalToken';
    public const SESSION_USER  = 'vendorPortalUser';
    public const SESSION_STATE = 'vendorConnectState';

    public function __construct(
        private readonly ?VendorSupportClient $client = null,
        private readonly ?Session $session = null,
    ) {
    }

    private function client(): VendorSupportClient
    {
        return $this->client ?? service('vendorSupportClient');
    }

    private function session(): Session
    {
        return $this->session ?? session();
    }

    public function isConnected(): bool
    {
        return $this->token() !== '';
    }

    public function token(): string
    {
        $token = $this->session()->get(self::SESSION_TOKEN);

        return is_string($token) ? $token : '';
    }

    /**
     * @return array{id: string, name: string, email: string|null}|null
     */
    public function user(): ?array
    {
        $user = $this->session()->get(self::SESSION_USER);

        if (! is_array($user)) {
            return null;
        }

        return [
            'id'    => isset($user['id']) && is_string($user['id']) ? $user['id'] : '',
            'name'  => isset($user['name']) && is_string($user['name']) ? $user['name'] : 'Madhuma Global account',
            'email' => isset($user['email']) && is_string($user['email']) ? $user['email'] : null,
        ];
    }

    /**
     * @throws VendorSupportException
     */
    public function login(string $email, string $password): void
    {
        $session = $this->client()->login($email, $password);
        $this->store($session['token'], $session['user']);
    }

    /**
     * @throws VendorSupportException
     */
    public function completeConnect(string $code, string $state): void
    {
        $expected = (string) $this->session()->get(self::SESSION_STATE);
        $this->session()->remove(self::SESSION_STATE);

        if ($expected === '' || ! hash_equals($expected, $state)) {
            throw new VendorSupportException('This sign-in request expired. Please connect your Madhuma Global account again.');
        }

        $session = $this->client()->exchangeConnectCode($code);
        $this->store($session['token'], $session['user']);
    }

    public function startConnect(): string
    {
        $state = bin2hex(random_bytes(16));
        $this->session()->set(self::SESSION_STATE, $state);

        $settings = service('siteSettings');
        $siteName = (string) $settings->get('site_name', config(\Config\MGV::class)->appName);
        $return   = rtrim($settings->siteUrl(), '/') . '/admin/support/callback';

        return $this->client()->connectUrl($return, $state, $siteName);
    }

    public function disconnect(): void
    {
        $token = $this->token();

        if ($token !== '') {
            try {
                $this->client()->logout($token);
            } catch (VendorSupportException) {
                // Local sign-out still succeeds if the remote token is already gone.
            }
        }

        $this->forget();
    }

    public function forget(): void
    {
        $this->session()->remove(self::SESSION_TOKEN);
        $this->session()->remove(self::SESSION_USER);
        $this->session()->remove(self::SESSION_STATE);
    }

    /**
     * @return list<array<string, mixed>>
     *
     * @throws VendorSupportException
     */
    public function tickets(): array
    {
        return $this->withToken(fn (string $token): array => $this->client()->tickets($token));
    }

    /**
     * @return array<string, mixed>
     *
     * @throws VendorSupportException
     */
    public function ticket(string $ticketId): array
    {
        return $this->withToken(fn (string $token): array => $this->client()->ticket($token, $ticketId));
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     *
     * @throws VendorSupportException
     */
    public function createTicket(array $data): array
    {
        return $this->withToken(fn (string $token): array => $this->client()->createTicket($token, $data));
    }

    /**
     * @return array<string, mixed>
     *
     * @throws VendorSupportException
     */
    public function reply(string $ticketId, string $body): array
    {
        return $this->withToken(fn (string $token): array => $this->client()->reply($token, $ticketId, $body));
    }

    /**
     * @param array{id: string, name: string, email: string|null} $user
     */
    private function store(string $token, array $user): void
    {
        $this->session()->set(self::SESSION_TOKEN, $token);
        $this->session()->set(self::SESSION_USER, $user);
    }

    /**
     * @template T
     *
     * @param callable(string): T $callback
     *
     * @return T
     *
     * @throws VendorSupportException
     */
    private function withToken(callable $callback): mixed
    {
        $token = $this->token();

        if ($token === '') {
            throw new VendorSupportException('Sign in with your Madhuma Global account to continue.', 401);
        }

        try {
            return $callback($token);
        } catch (VendorSupportException $e) {
            if ($e->isUnauthorized()) {
                $this->forget();
            }

            throw $e;
        }
    }
}

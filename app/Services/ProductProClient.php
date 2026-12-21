<?php

namespace App\Services;

use App\Exceptions\ProductProException;
use CodeIgniter\HTTP\CURLRequest;
use Config\MgOne;
use Config\MGV;
use Config\Services;
use Throwable;

/**
 * Checks a Pro license with Madhuma Global. Free core never depends on this call.
 */
class ProductProClient
{
    public function __construct(
        private readonly ?MgOne $mgOne = null,
        private readonly ?MGV $mgv = null,
        private readonly ?CURLRequest $http = null,
    ) {
    }

    /**
     * @return array{valid: bool, expires_at: string|null}
     *
     * @throws ProductProException
     */
    public function validate(string $licenseKey, string $siteUrl): array
    {
        $base = rtrim($this->mgOne()->baseUrl, '/');

        if ($base === '') {
            throw new ProductProException('The Madhuma Global API URL is not configured.');
        }

        $url = $base . '/products/' . rawurlencode($this->mgOne()->productCode) . '/pro/validate';

        try {
            $response = $this->http()->post($url, [
                'headers' => [
                    'Accept'       => 'application/json',
                    'Content-Type' => 'application/json',
                    'User-Agent'   => 'MGV-Learn-Pro/' . $this->mgv()->version,
                ],
                'json'        => [
                    'license_key' => $licenseKey,
                    'site_url'    => $siteUrl,
                ],
                'http_errors' => false,
            ]);
        } catch (Throwable $e) {
            throw new ProductProException('Madhuma Global could not be reached. Please try again.', 0, $e);
        }

        $status  = $response->getStatusCode();
        $decoded = json_decode((string) $response->getBody(), true);

        if ($status >= 400 || ! is_array($decoded) || ! is_array($decoded['data'] ?? null)) {
            throw new ProductProException('The Pro license could not be checked. Please try again.');
        }

        $expires = $decoded['data']['expires_at'] ?? null;

        return [
            'valid'      => (bool) ($decoded['data']['valid'] ?? false),
            'expires_at' => is_string($expires) && $expires !== '' ? $expires : null,
        ];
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
}

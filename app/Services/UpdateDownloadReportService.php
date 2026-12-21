<?php

namespace App\Services;

use Closure;
use Config\App;
use Config\MgOne;
use Config\MGV;
use Config\Services;
use Throwable;

/**
 * Tells Madhuma Global that this site downloaded an update.
 *
 * Reporting is optional. If Madhuma Global is unreachable, the update still
 * continues from the release archive.
 */
class UpdateDownloadReportService
{
    /** @var (Closure(array<string, mixed>): bool)|null */
    private ?Closure $sender;

    private string $storePath;

    /**
     * @param (Closure(array<string, mixed>): bool)|null $sender
     */
    public function __construct(?Closure $sender = null, ?string $storePath = null)
    {
        $this->sender    = $sender;
        $this->storePath = $storePath ?? (WRITEPATH . 'updates/installation.json');
    }

    public function record(string $version): void
    {
        if ($this->sender === null && ENVIRONMENT === 'testing') {
            return;
        }

        try {
            $payload = $this->payload($version);

            if ($this->sender !== null) {
                ($this->sender)($payload);

                return;
            }

            $this->send($payload);
        } catch (Throwable) {
            // The site update must not depend on this report.
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(string $version): array
    {
        $baseUrl = rtrim((string) config(App::class)->baseURL, '/');
        $host    = parse_url($baseUrl, PHP_URL_HOST);

        $payload = [
            'product_version' => $version,
            'site_url'        => $baseUrl !== '' ? $baseUrl . '/' : null,
            'domain'          => is_string($host) ? $host : null,
        ];

        $key = $this->storedKey();
        if ($key !== null) {
            $payload['installation_key'] = $key;
        }

        return $payload;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function send(array $payload): void
    {
        $mgOne = config(MgOne::class);
        $base  = rtrim($mgOne->baseUrl, '/');

        if ($base === '') {
            return;
        }

        $client = Services::curlrequest([
            'timeout'         => 3,
            'connect_timeout' => 2,
            'http_errors'     => false,
            'allow_redirects' => false,
        ], null, null, false);

        $client->post(
            $base . '/products/' . rawurlencode($mgOne->productCode) . '/public/downloads',
            [
                'headers' => [
                    'Accept'       => 'application/json',
                    'Content-Type' => 'application/json',
                    'User-Agent'   => 'MGV-Learn/' . config(MGV::class)->version,
                ],
                'json' => $payload,
            ]
        );
    }

    private function storedKey(): ?string
    {
        if (! is_file($this->storePath)) {
            return null;
        }

        $decoded = json_decode((string) file_get_contents($this->storePath), true);
        $key     = is_array($decoded) ? ($decoded['installation_key'] ?? null) : null;

        return is_string($key) && $key !== '' ? $key : null;
    }
}

<?php

namespace App\Services;

use Closure;
use CodeIgniter\Cache\CacheInterface;
use Config\App;
use Config\MgOne;
use Config\MGV;
use Config\Services;
use Throwable;

/**
 * Tells Madhuma Global that this MGV Learn site is active.
 *
 * The report is optional for running the product. A failed check-in is cached
 * for an hour so a down vendor site does not slow the admin panel. The
 * installation key stays in writable storage, which an update does not replace.
 */
class InstallationReportService
{
    public const CACHE_KEY = 'mgv_install_report';

    public const CACHE_TTL = 86400;

    public const FAILURE_TTL = 3600;

    private CacheInterface $cache;

    /** @var (Closure(array<string, mixed>): ?array<string, mixed>)|null */
    private ?Closure $sender;

    private string $storePath;

    private bool $reported = false;

    /**
     * @param (Closure(array<string, mixed>): ?array<string, mixed>)|null $sender
     */
    public function __construct(
        ?CacheInterface $cache = null,
        ?Closure $sender = null,
        ?string $storePath = null,
    ) {
        $this->cache     = $cache ?? service('cache');
        $this->sender    = $sender;
        $this->storePath = $storePath ?? (WRITEPATH . 'updates/installation.json');
    }

    public function report(): void
    {
        if ($this->reported) {
            return;
        }

        $this->reported = true;

        if ($this->sender === null && ENVIRONMENT === 'testing') {
            return;
        }

        if ($this->cache->get(self::CACHE_KEY)) {
            return;
        }

        $lock = $this->acquireLock();

        try {
            if ($this->cache->get(self::CACHE_KEY)) {
                return;
            }

            $payload = $this->payload();
            $result  = $this->sender !== null ? ($this->sender)($payload) : $this->send($payload);

            if (! is_array($result)) {
                $this->cache->save(self::CACHE_KEY, ['ok' => false], self::FAILURE_TTL);

                return;
            }

            $key = $result['installation_key'] ?? null;
            if (is_string($key) && $key !== '') {
                $this->storeKey($key);
            }

            $this->cache->save(self::CACHE_KEY, ['ok' => true], self::CACHE_TTL);
        } catch (Throwable) {
            $this->cache->save(self::CACHE_KEY, ['ok' => false], self::FAILURE_TTL);
        } finally {
            $this->releaseLock($lock);
        }
    }

    public function forget(): void
    {
        $this->cache->delete(self::CACHE_KEY);
        $this->reported = false;
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(): array
    {
        $baseUrl = rtrim((string) config(App::class)->baseURL, '/');
        $host    = parse_url($baseUrl, PHP_URL_HOST);

        $payload = [
            'site_url'        => $baseUrl !== '' ? $baseUrl . '/' : null,
            'domain'          => is_string($host) ? $host : null,
            'product_version' => config(MGV::class)->version,
            'update_channel'  => 'stable',
            'license_status'  => 'none',
        ];

        $key = $this->storedKey();
        if ($key !== null) {
            $payload['installation_key'] = $key;
        }

        return $payload;
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed>|null
     */
    private function send(array $payload): ?array
    {
        $mgOne = config(MgOne::class);
        $base  = rtrim($mgOne->baseUrl, '/');

        if ($base === '') {
            return null;
        }

        $client = Services::curlrequest([
            'timeout'         => 3,
            'connect_timeout' => 2,
            'http_errors'     => false,
            'allow_redirects' => false,
        ], null, null, false);

        $response = $client->post(
            $base . '/products/' . rawurlencode($mgOne->productCode) . '/public/installations/check-in',
            [
                'headers' => [
                    'Accept'       => 'application/json',
                    'Content-Type' => 'application/json',
                    'User-Agent'   => 'MGV-Learn/' . config(MGV::class)->version,
                ],
                'json' => $payload,
            ]
        );

        $status = $response->getStatusCode();
        if ($status !== 200 && $status !== 201) {
            return null;
        }

        $decoded = json_decode((string) $response->getBody(), true);
        $data    = is_array($decoded) ? ($decoded['data'] ?? null) : null;

        return is_array($data) ? $data : null;
    }

    /**
     * @return resource|null
     */
    private function acquireLock()
    {
        $directory = dirname($this->storePath);

        if (! is_dir($directory) && ! mkdir($directory, 0750, true) && ! is_dir($directory)) {
            return null;
        }

        $handle = fopen($this->storePath . '.lock', 'c');

        if ($handle === false) {
            return null;
        }

        flock($handle, LOCK_EX);

        return $handle;
    }

    /**
     * @param resource|null $handle
     */
    private function releaseLock($handle): void
    {
        if (! is_resource($handle)) {
            return;
        }

        flock($handle, LOCK_UN);
        fclose($handle);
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

    private function storeKey(string $key): void
    {
        $directory = dirname($this->storePath);

        if (! is_dir($directory) && ! mkdir($directory, 0750, true) && ! is_dir($directory)) {
            return;
        }

        file_put_contents(
            $this->storePath,
            json_encode(['installation_key' => $key], JSON_UNESCAPED_SLASHES),
            LOCK_EX
        );
    }
}

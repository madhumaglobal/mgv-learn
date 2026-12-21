<?php

namespace App\Services;

use Closure;
use CodeIgniter\Cache\CacheInterface;
use Config\MgOne;
use Config\MGV;
use Config\Services;
use Throwable;

/**
 * Tells an admin when a newer MGV Learn release has been published.
 *
 * The source of truth is Madhuma Global. The result is cached for a day,
 * including "nothing newer" and "Madhuma Global could not be reached", so an
 * admin page does not call out on every request. If Madhuma Global is down,
 * the site keeps running and simply shows no update notice. The product page
 * URL is built here; a URL in the response is never shown.
 */
class UpdateCheckService
{
    public const CACHE_KEY = 'mgv_release_check';

    public const CACHE_TTL = 86400;

    private CacheInterface $cache;

    private string $installedVersion;

    /** @var (Closure(): ?array<string, mixed>)|null */
    private ?Closure $fetcher;

    private bool $resolved = false;

    /** @var array{version: string, url: string, notes: string}|null */
    private ?array $resolvedUpdate = null;

    /**
     * @param (Closure(): ?array<string, mixed>)|null $fetcher
     */
    public function __construct(?CacheInterface $cache = null, ?Closure $fetcher = null, ?string $installedVersion = null)
    {
        $this->cache            = $cache ?? service('cache');
        $this->fetcher          = $fetcher;
        $this->installedVersion = $installedVersion ?? config(MGV::class)->version;
    }

    /**
     * A newer stable release, or null when this install is current or the check cannot run.
     *
     * @return array{version: string, url: string, notes: string}|null
     */
    public function availableUpdate(): ?array
    {
        if ($this->resolved) {
            return $this->resolvedUpdate;
        }

        $this->resolved       = true;
        $this->resolvedUpdate = $this->lookup();

        return $this->resolvedUpdate;
    }

    /**
     * Drops the cached result so the next check asks Madhuma Global again.
     */
    public function forget(): void
    {
        $this->cache->delete(self::CACHE_KEY);
        $this->resolved       = false;
        $this->resolvedUpdate = null;
    }

    /**
     * @return array{version: string, url: string, notes: string}|null
     */
    private function lookup(): ?array
    {
        // Feature tests render admin pages. Skip the network unless a test supplies a release.
        if ($this->fetcher === null && ENVIRONMENT === 'testing') {
            return null;
        }

        // A local .env preview is only for reviewing the admin notice. An injected
        // release, including the test suite, keeps the normal check.
        if ($this->fetcher === null) {
            $preview = $this->previewUpdate();

            if ($preview !== null) {
                return $preview;
            }
        }

        $cached = $this->cache->get(self::CACHE_KEY);

        if (is_array($cached) && array_key_exists('update', $cached)) {
            return $cached['update'] === null ? null : $this->notice($cached['update']);
        }

        try {
            $release = $this->fetcher !== null ? ($this->fetcher)() : $this->fetchLatestRelease();
        } catch (Throwable) {
            $release = null;
        }

        $update = is_array($release) ? $this->noticeFromRelease($release) : null;
        $this->cache->save(self::CACHE_KEY, ['update' => $update], self::CACHE_TTL);

        return $update;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function fetchLatestRelease(): ?array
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
            $base . '/products/' . rawurlencode($mgOne->productCode) . '/public/updates/check',
            [
                'headers' => [
                    'Accept'       => 'application/json',
                    'Content-Type' => 'application/json',
                    'User-Agent'   => 'MGV-Learn/' . $this->installedVersion,
                ],
                'json' => [
                    'current_version' => $this->installedVersion,
                    'channel'         => 'stable',
                ],
            ]
        );

        if ($response->getStatusCode() !== 200) {
            return null;
        }

        $decoded = json_decode((string) $response->getBody(), true);
        $data    = is_array($decoded) ? ($decoded['data'] ?? null) : null;

        return is_array($data) ? $data : null;
    }

    /**
     * @param array<string, mixed> $release
     *
     * @return array{version: string, url: string, notes: string}|null
     */
    private function noticeFromRelease(array $release): ?array
    {
        $latest  = is_array($release['latest_release'] ?? null) ? $release['latest_release'] : [];
        $version = $this->normalizeVersion($release['latest_version'] ?? ($latest['version'] ?? ($release['version'] ?? null)));

        if ($version === null || version_compare($this->installedVersion, $version, '>=')) {
            return null;
        }

        $notes = $latest['changelog'] ?? ($release['changelog'] ?? ($release['notes'] ?? ''));

        return [
            'version' => $version,
            'url'     => $this->productPageUrl(),
            'notes'   => $this->plainNotes($notes),
        ];
    }

    /**
     * @return array{version: string, url: string, notes: string}|null
     */
    private function notice(mixed $cached): ?array
    {
        if (! is_array($cached)) {
            return null;
        }

        $version = $this->normalizeVersion($cached['version'] ?? null);
        $url     = $cached['url'] ?? null;

        if ($version === null || $url !== $this->productPageUrl()) {
            return null;
        }

        if (version_compare($this->installedVersion, $version, '>=')) {
            return null;
        }

        return [
            'version' => $version,
            'url'     => $url,
            'notes'   => $this->plainNotes($cached['notes'] ?? ''),
        ];
    }

    private function plainNotes(mixed $body): string
    {
        if (! is_string($body)) {
            return '';
        }

        $withoutCode = preg_replace('/<(script|style)\b[^>]*>.*?<\/\1>/is', '', $body) ?? '';
        $notes       = strip_tags($withoutCode);
        $notes       = preg_replace('#https?://(?:www\.)?github\.com/\S+#i', '', $notes) ?? '';
        $notes       = preg_replace('/\bGitHub\b/i', '', $notes) ?? '';
        $notes       = trim(preg_replace('/\s+/u', ' ', $notes) ?? '');
        $notes       = preg_replace('/(?:\s+\b(?:see|on|at|via)\b)+\s*\.?\s*$/i', '', $notes) ?? '';
        $notes       = trim($notes);

        if ($notes === '') {
            return '';
        }

        return mb_substr($notes, 0, 2000);
    }

    /**
     * @return array{version: string, url: string, notes: string}|null
     */
    private function previewUpdate(): ?array
    {
        $version = $this->normalizeVersion(config(MGV::class)->previewUpdate);

        if ($version === null || version_compare($this->installedVersion, $version, '>=')) {
            return null;
        }

        return [
            'version' => $version,
            'url'     => $this->productPageUrl(),
            'notes'   => 'Temporary preview of the update notice. Remove mgv.previewUpdate from .env when you are finished reviewing it.',
        ];
    }

    private function productPageUrl(): string
    {
        $base = rtrim(config(MGV::class)->vendorUrl !== '' ? config(MGV::class)->vendorUrl : 'https://madhumaglobal.com', '/');

        return $base . '/products/mgv-learn';
    }

    private function normalizeVersion(mixed $tag): ?string
    {
        if (! is_string($tag)) {
            return null;
        }

        $version = preg_replace('/^[vV]/', '', trim($tag)) ?? '';

        if (! preg_match('/^\d+\.\d+\.\d+(?:[-.][0-9A-Za-z.]+)?$/', $version)) {
            return null;
        }

        return $version;
    }
}

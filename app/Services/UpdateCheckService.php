<?php

namespace App\Services;

use Closure;
use CodeIgniter\Cache\CacheInterface;
use Config\MGV;
use Config\Services;
use Throwable;

/**
 * Tells an admin when a newer MGV Learn release has been published.
 *
 * The source of truth is the latest stable GitHub release. The result is cached
 * for a day, including "nothing newer" and "GitHub could not be reached", so an
 * admin page does not call out on every request. The release page URL is built
 * here from the tag; a URL in the response is never shown.
 */
class UpdateCheckService
{
    public const CACHE_KEY = 'mgv_release_check';

    public const CACHE_TTL = 86400;

    public const LATEST_RELEASE_URL = 'https://api.github.com/repos/madhumaglobal/mgv-learn/releases/latest';

    private const RELEASE_PAGE = 'https://github.com/madhumaglobal/mgv-learn/releases/tag/v';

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
        $this->cache             = $cache ?? service('cache');
        $this->fetcher           = $fetcher;
        $this->installedVersion  = $installedVersion ?? config(MGV::class)->version;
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
     * Drops the cached result so the next check asks GitHub again.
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
        $client = Services::curlrequest([
            'timeout'         => 3,
            'connect_timeout' => 2,
            'http_errors'     => false,
            'allow_redirects' => false,
        ], null, null, false);

        $response = $client->request('GET', self::LATEST_RELEASE_URL, [
            'headers' => [
                'Accept'               => 'application/vnd.github+json',
                'User-Agent'           => 'MGV-Learn/' . $this->installedVersion,
                'X-GitHub-Api-Version' => '2022-11-28',
            ],
        ]);

        if ($response->getStatusCode() !== 200) {
            return null;
        }

        $decoded = json_decode((string) $response->getBody(), true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * @param array<string, mixed> $release
     *
     * @return array{version: string, url: string, notes: string}|null
     */
    private function noticeFromRelease(array $release): ?array
    {
        if (! empty($release['draft']) || ! empty($release['prerelease'])) {
            return null;
        }

        $version = $this->normalizeVersion($release['tag_name'] ?? null);

        if ($version === null || version_compare($this->installedVersion, $version, '>=')) {
            return null;
        }

        return [
            'version' => $version,
            'url'     => self::RELEASE_PAGE . $version,
            'notes'   => $this->plainNotes($release['body'] ?? ''),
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

        if ($version === null || $url !== self::RELEASE_PAGE . $version) {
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
            'url'     => self::RELEASE_PAGE . $version,
            'notes'   => 'Temporary preview of the update notice. Remove mgv.previewUpdate from .env when you are finished reviewing it.',
        ];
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

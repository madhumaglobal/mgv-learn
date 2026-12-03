<?php

namespace App\Libraries;

use CodeIgniter\Cache\CacheInterface;

/**
 * Fixed-window attempt counter backed by the configured cache handler.
 *
 * Uses the file cache by default, so it works on shared hosting without Redis.
 * Counters are best-effort (not atomic across concurrent requests), which is
 * acceptable for brute-force mitigation.
 */
class RateLimiter
{
    private CacheInterface $cache;

    public function __construct(?CacheInterface $cache = null)
    {
        $this->cache = $cache ?? service('cache');
    }

    public function tooManyAttempts(string $key, int $maxAttempts): bool
    {
        return $this->attempts($key) >= $maxAttempts;
    }

    public function attempts(string $key): int
    {
        $record = $this->record($key);

        return $record === null ? 0 : $record['count'];
    }

    /**
     * Records an attempt and returns the updated attempt count for the window.
     */
    public function hit(string $key, int $decaySeconds): int
    {
        $record = $this->record($key) ?? ['count' => 0, 'expires_at' => time() + $decaySeconds];
        $record['count']++;

        $this->cache->save($this->cacheKey($key), $record, max(1, $record['expires_at'] - time()));

        return $record['count'];
    }

    /**
     * Seconds remaining until the current window resets.
     */
    public function availableIn(string $key): int
    {
        $record = $this->record($key);

        return $record === null ? 0 : max(0, $record['expires_at'] - time());
    }

    public function clear(string $key): void
    {
        $this->cache->delete($this->cacheKey($key));
    }

    /**
     * @return array{count: int, expires_at: int}|null
     */
    private function record(string $key): ?array
    {
        $record = $this->cache->get($this->cacheKey($key));

        if (! is_array($record) || ! isset($record['count'], $record['expires_at']) || $record['expires_at'] <= time()) {
            return null;
        }

        return ['count' => (int) $record['count'], 'expires_at' => (int) $record['expires_at']];
    }

    private function cacheKey(string $key): string
    {
        return 'pankh_rl_' . hash('sha256', $key);
    }
}

<?php

namespace App\Services;

use App\Libraries\RateLimiter;

/**
 * Brute-force protection for login forms.
 *
 * Two independent windows are enforced:
 * - per email + IP address: blocks password guessing against a single account
 * - per IP address: blocks credential spraying across many accounts
 */
class LoginThrottle
{
    public const MAX_ATTEMPTS_PER_ACCOUNT = 5;
    public const MAX_ATTEMPTS_PER_IP      = 20;
    public const DECAY_SECONDS            = 900;

    private RateLimiter $limiter;

    public function __construct(?RateLimiter $limiter = null)
    {
        $this->limiter = $limiter ?? new RateLimiter();
    }

    /**
     * Returns the number of seconds the caller must wait, or 0 if not locked.
     */
    public function lockedFor(string $email, string $ip): int
    {
        $wait = 0;

        if ($this->limiter->tooManyAttempts($this->accountKey($email, $ip), self::MAX_ATTEMPTS_PER_ACCOUNT)) {
            $wait = max($wait, $this->limiter->availableIn($this->accountKey($email, $ip)));
        }

        if ($this->limiter->tooManyAttempts($this->ipKey($ip), self::MAX_ATTEMPTS_PER_IP)) {
            $wait = max($wait, $this->limiter->availableIn($this->ipKey($ip)));
        }

        return $wait;
    }

    public function recordFailure(string $email, string $ip): void
    {
        $this->limiter->hit($this->accountKey($email, $ip), self::DECAY_SECONDS);
        $this->limiter->hit($this->ipKey($ip), self::DECAY_SECONDS);
    }

    public function clear(string $email, string $ip): void
    {
        $this->limiter->clear($this->accountKey($email, $ip));
    }

    private function accountKey(string $email, string $ip): string
    {
        return 'login:account:' . strtolower(trim($email)) . '|' . $ip;
    }

    private function ipKey(string $ip): string
    {
        return 'login:ip:' . $ip;
    }
}

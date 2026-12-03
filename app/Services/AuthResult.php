<?php

namespace App\Services;

/**
 * Outcome of an authentication attempt.
 */
final class AuthResult
{
    public const SUCCESS  = 'success';
    public const INVALID  = 'invalid';
    public const INACTIVE = 'inactive';

    /**
     * @param array<string, mixed>|null $user Sanitized user record (no password hash)
     */
    public function __construct(
        public readonly string $status,
        public readonly ?array $user = null,
    ) {
    }

    public function succeeded(): bool
    {
        return $this->status === self::SUCCESS;
    }
}

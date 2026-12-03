<?php

namespace App\Libraries;

/**
 * Secure password hashing helper for MGV Learn.
 *
 * Uses PHP's native Argon2id algorithm when available on the host PHP build,
 * falling back cleanly to PASSWORD_DEFAULT (Bcrypt) for shared hosting portability.
 */
class PasswordHasher
{
    private string|int $algorithm;

    /**
     * @var array<string, mixed>
     */
    private array $options;

    public function __construct(?string $algorithm = null, array $options = [])
    {
        if ($algorithm !== null) {
            $this->algorithm = $algorithm;
        } else {
            $this->algorithm = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
        }

        $this->options = $options;
    }

    public function hash(string $plainPassword): string
    {
        return password_hash($plainPassword, $this->algorithm, $this->options);
    }

    public function verify(string $plainPassword, string $hash): bool
    {
        return password_verify($plainPassword, $hash);
    }

    public function needsRehash(string $hash): bool
    {
        return password_needs_rehash($hash, $this->algorithm, $this->options);
    }

    public function isHashed(string $value): bool
    {
        $info = password_get_info($value);

        return ! empty($info['algo']);
    }
}

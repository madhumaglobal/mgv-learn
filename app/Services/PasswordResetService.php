<?php

namespace App\Services;

use App\Models\PasswordResetTokenModel;
use App\Models\UserModel;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use RuntimeException;

/**
 * Email-based password reset flow.
 *
 * - Tokens are 256-bit random values; only their SHA-256 hash is stored.
 * - Tokens expire after TOKEN_TTL seconds and are single-use.
 * - Requesting a reset never reveals whether an email is registered.
 */
class PasswordResetService
{
    public const TOKEN_TTL = 3600;

    private UserModel $users;
    private PasswordResetTokenModel $tokens;
    private BaseConnection $db;
    private ?MailService $mail;

    public function __construct(
        ?UserModel $users = null,
        ?PasswordResetTokenModel $tokens = null,
        ?BaseConnection $db = null,
        ?MailService $mail = null,
    ) {
        $this->users  = $users ?? model(UserModel::class);
        $this->tokens = $tokens ?? model(PasswordResetTokenModel::class);
        $this->db     = $db ?? Database::connect();
        $this->mail   = $mail;
    }

    /**
     * Mail is configured when a sender address is set and the selected protocol
     * has the settings it needs, from .env or Admin → Email settings.
     */
    public function isMailConfigured(): bool
    {
        return $this->mail()->isConfigured();
    }

    private function mail(): MailService
    {
        return $this->mail ?? service('siteMail');
    }

    /**
     * Issues a reset token and emails the link if the account exists and is active.
     * Silently does nothing otherwise to prevent account enumeration.
     */
    public function requestReset(string $email): void
    {
        if (! $this->isMailConfigured()) {
            throw new RuntimeException('Password reset email is not configured.');
        }

        $user = $this->users->findByEmail($email);

        if ($user === null || $user['status'] !== UserModel::STATUS_ACTIVE) {
            return;
        }

        $plainToken = $this->issueToken((int) $user['id']);

        $this->sendResetEmail($user, $plainToken);
    }

    /**
     * Creates a new token for the user, invalidating any previous ones.
     * Returns the plain token (to be sent to the user, never stored).
     */
    public function issueToken(int $userId): string
    {
        $plainToken = bin2hex(random_bytes(32));

        $this->db->transStart();
        $this->tokens->deleteForUser($userId);
        $this->tokens->insert([
            'user_id'    => $userId,
            'token_hash' => $this->hashToken($plainToken),
            'expires_at' => gmdate('Y-m-d H:i:s', time() + self::TOKEN_TTL),
            'used_at'    => null,
        ]);
        $this->db->transComplete();

        if ($this->db->transStatus() === false) {
            throw new RuntimeException('Unable to create password reset token.');
        }

        return $plainToken;
    }

    public function isTokenValid(string $plainToken): bool
    {
        return $this->findUsableToken($plainToken) !== null;
    }

    /**
     * Sets a new password for the token owner and consumes the token atomically.
     * Returns false if the token is invalid, expired, or already used.
     */
    public function resetPassword(string $plainToken, string $newPassword): bool
    {
        $token = $this->findUsableToken($plainToken);

        if ($token === null) {
            return false;
        }

        $user = $this->users->find((int) $token['user_id']);

        if ($user === null || $user['status'] !== UserModel::STATUS_ACTIVE) {
            return false;
        }

        $this->db->transBegin();

        try {
            $updated = $this->users->update((int) $user['id'], [
                'id'       => (int) $user['id'],
                'password' => $newPassword,
            ]);

            if (! $updated) {
                throw new RuntimeException(implode(' ', $this->users->errors()) ?: 'Unable to update password.');
            }

            $this->tokens->deleteForUser((int) $user['id']);

            if ($this->db->transStatus() === false) {
                throw new RuntimeException('Database transaction failed while resetting password.');
            }

            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();

            throw $e;
        }

        return true;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function findUsableToken(string $plainToken): ?array
    {
        if (! preg_match('/\A[a-f0-9]{64}\z/', $plainToken)) {
            return null;
        }

        return $this->tokens->findUsable($this->hashToken($plainToken));
    }

    private function hashToken(string $plainToken): string
    {
        return hash('sha256', $plainToken);
    }

    /**
     * @param array<string, mixed> $user
     */
    private function sendResetEmail(array $user, string $plainToken): void
    {
        $settings = service('siteSettings');
        $siteName = (string) $settings->get('site_name');
        $resetUrl = url_to('web.password.reset', $plainToken);
        $minutes  = (int) (self::TOKEN_TTL / 60);

        $email = $this->mail()->newEmail();
        $email->setTo((string) $user['email']);
        $email->setSubject("Reset your {$siteName} password");
        $email->setMailType('html');
        $email->setMessage(view('emails/password_reset', [
            'siteName' => $siteName,
            'userName' => (string) $user['name'],
            'resetUrl' => $resetUrl,
            'minutes'  => $minutes,
        ], ['saveData' => false]));
        $email->setAltMessage(
            "Hello {$user['name']},\n\nUse the link below to reset your {$siteName} password. "
            . "It expires in {$minutes} minutes.\n\n{$resetUrl}\n\n"
            . "If you did not request a password reset, you can ignore this email."
        );

        $this->mail()->deliver($email, 'Password reset email');
    }
}

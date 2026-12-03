<?php

namespace App\Services;

use App\Libraries\PasswordHasher;
use App\Models\UserModel;
use CodeIgniter\Session\SessionInterface;

/**
 * Session-based authentication service for Pankh LMS.
 *
 * - Passwords are verified with PasswordHasher (Argon2id / Bcrypt) and
 *   transparently rehashed when the algorithm or cost changes.
 * - The session ID is regenerated on login and logout to prevent fixation.
 * - Only the user ID is stored in the session; role and status are re-read
 *   from the database on each request so deactivation takes effect immediately.
 */
class AuthService
{
    public const SESSION_USER_ID = 'pankh_auth_user_id';

    private UserModel $users;
    private PasswordHasher $hasher;
    private SessionInterface $session;

    /**
     * @var array<string, mixed>|null
     */
    private ?array $resolvedUser = null;

    private ?int $resolvedForId = null;

    private bool $resolved = false;

    public function __construct(?UserModel $users = null, ?PasswordHasher $hasher = null, ?SessionInterface $session = null)
    {
        $this->users   = $users ?? model(UserModel::class);
        $this->hasher  = $hasher ?? new PasswordHasher();
        $this->session = $session ?? service('session');
    }

    /**
     * @param list<string> $allowedRoles Restrict login to these roles (empty = any role)
     */
    public function attempt(string $email, string $plainPassword, array $allowedRoles = []): AuthResult
    {
        $user = $this->users->findByEmail($email);

        if ($user === null) {
            // Spend comparable time to a real verification so response timing
            // does not reveal whether the email is registered.
            $this->hasher->hash($plainPassword);

            return new AuthResult(AuthResult::INVALID);
        }

        if (! $this->hasher->verify($plainPassword, (string) $user['password'])) {
            return new AuthResult(AuthResult::INVALID);
        }

        if ($allowedRoles !== [] && ! in_array($user['role'], $allowedRoles, true)) {
            return new AuthResult(AuthResult::INVALID);
        }

        if ($user['status'] !== UserModel::STATUS_ACTIVE) {
            return new AuthResult(AuthResult::INACTIVE);
        }

        if ($this->hasher->needsRehash((string) $user['password'])) {
            $this->users->skipValidation(true)->update($user['id'], [
                'password' => $this->hasher->hash($plainPassword),
            ]);
            $this->users->skipValidation(false);
        }

        $this->login($user);

        return new AuthResult(AuthResult::SUCCESS, $this->sanitize($user));
    }

    /**
     * @param array<string, mixed> $user
     */
    public function login(array $user): void
    {
        $this->session->regenerate(true);
        $this->session->set(self::SESSION_USER_ID, (int) $user['id']);

        $this->resolvedUser  = $this->sanitize($user);
        $this->resolvedForId = (int) $user['id'];
        $this->resolved      = true;
    }

    public function logout(): void
    {
        $this->session->remove(self::SESSION_USER_ID);
        $this->session->regenerate(true);

        $this->refresh();
    }

    public function check(): bool
    {
        return $this->user() !== null;
    }

    public function id(): ?int
    {
        $user = $this->user();

        return $user === null ? null : (int) $user['id'];
    }

    /**
     * Returns the authenticated, active user without the password hash.
     *
     * @return array<string, mixed>|null
     */
    public function user(): ?array
    {
        $sessionId = $this->session->get(self::SESSION_USER_ID);
        $sessionId = $sessionId === null ? null : (int) $sessionId;

        if ($this->resolved && $this->resolvedForId === $sessionId) {
            return $this->resolvedUser;
        }

        $this->resolved      = true;
        $this->resolvedForId = $sessionId;
        $this->resolvedUser  = null;

        if ($sessionId === null) {
            return null;
        }

        $user = $this->users->find($sessionId);

        if ($user === null || $user['status'] !== UserModel::STATUS_ACTIVE) {
            $this->session->remove(self::SESSION_USER_ID);
            $this->resolvedForId = null;

            return null;
        }

        $this->resolvedUser = $this->sanitize($user);

        return $this->resolvedUser;
    }

    public function hasRole(string $role): bool
    {
        $user = $this->user();

        return $user !== null && $user['role'] === $role;
    }

    /**
     * Forces the next user() call to reload from the database.
     */
    public function refresh(): void
    {
        $this->resolved      = false;
        $this->resolvedForId = null;
        $this->resolvedUser  = null;
    }

    /**
     * Where to send a user who just signed in or registered: the URL remembered by
     * AuthFilter if it belongs to the user's own area, otherwise their home page.
     * The remembered URL is consumed.
     *
     * @param array<string, mixed> $user
     */
    public function pullIntendedUrl(array $user): string
    {
        helper('url');

        $home     = url_to(self::homeRouteFor((string) $user['role']));
        $intended = $this->session->get(\App\Filters\AuthFilter::INTENDED_URL_KEY);
        $this->session->remove(\App\Filters\AuthFilter::INTENDED_URL_KEY);

        if (is_string($intended) && str_starts_with($intended, rtrim($home, '/'))) {
            return $intended;
        }

        return $home;
    }

    /**
     * Named route of the landing page for a role.
     */
    public static function homeRouteFor(string $role): string
    {
        return $role === UserModel::ROLE_ADMIN ? 'admin.dashboard' : 'student.dashboard';
    }

    /**
     * @param array<string, mixed> $user
     *
     * @return array<string, mixed>
     */
    private function sanitize(array $user): array
    {
        unset($user['password']);

        return $user;
    }
}

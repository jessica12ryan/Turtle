<?php

namespace App\Core;

class Auth
{
    private const IMPERSONATOR_SESSION_KEY = 'impersonator_id';

    /** Roles an admin may view the application as. Admins are deliberately excluded. */
    public const IMPERSONATABLE_ROLES = ['landlord', 'property_manager', 'maintenance', 'tenant'];

    private static ?Auth $instance = null;

    private function __construct()
    {
    }

    public static function instance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function check(): bool
    {
        return isset($_SESSION['user_id']);
    }

    public function user(): ?array
    {
        if (!$this->check()) {
            return null;
        }

        try {
            return Database::fetch(
                "SELECT id, name, email, phone, role, secondary_roles, avatar_path, theme, language, timezone, must_change_password, archived_at FROM users WHERE id = ? AND archived_at IS NULL",
                [$_SESSION['user_id']]
            );
        } catch (\Throwable $e) {
            // Older installs may not have run the avatar_path migration yet.
            return Database::fetch(
                "SELECT id, name, email, phone, role, secondary_roles, theme, language, timezone, must_change_password, archived_at FROM users WHERE id = ? AND archived_at IS NULL",
                [$_SESSION['user_id']]
            );
        }
    }

    public function id(): ?int
    {
        return isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
    }

    /**
     * True only when the session carries a server-set impersonator identity.
     * Never derive this from request input.
     */
    public function isImpersonating(): bool
    {
        return $this->impersonatorId() !== null;
    }

    public function impersonatorId(): ?int
    {
        $id = $_SESSION[self::IMPERSONATOR_SESSION_KEY] ?? null;
        if (!is_int($id) && !(is_string($id) && ctype_digit($id))) {
            return null;
        }
        $id = (int) $id;
        return $id > 0 ? $id : null;
    }

    /**
     * The real administrator for the current session, or null when the stored
     * impersonator is missing, archived, or is no longer an admin.
     */
    public function impersonator(): ?array
    {
        $id = $this->impersonatorId();
        if ($id === null) {
            return null;
        }

        $user = Database::fetch(
            "SELECT id, name, email, role, archived_at FROM users WHERE id = ? AND archived_at IS NULL",
            [$id]
        );

        return ($user && $user['role'] === 'admin') ? $user : null;
    }

    /**
     * The real actor behind this session: the impersonator while viewing as
     * somebody else, otherwise the effective user.
     */
    public function realUser(): ?array
    {
        if ($this->isImpersonating()) {
            return $this->impersonator();
        }
        return $this->user();
    }

    public function realId(): ?int
    {
        if ($this->isImpersonating()) {
            return $this->impersonatorId();
        }
        return $this->id();
    }

    /**
     * Start an admin-only "View As" session. The target must be an active,
     * non-admin user. Returns false for every invalid request.
     */
    public function startImpersonation(int $targetId): bool
    {
        // Chained or lateral switching is not allowed. An impersonated session
        // must be stopped before another account can be viewed.
        if ($this->isImpersonating()) {
            return false;
        }

        $actor = $this->user();
        if (!$actor || $actor['role'] !== 'admin' || (int) $actor['id'] <= 0) {
            return false;
        }

        $target = Database::fetch(
            "SELECT id, name, email, role, secondary_roles, archived_at FROM users WHERE id = ?",
            [$targetId]
        );
        if (
            !$target
            || $target['archived_at'] !== null
            || !in_array($target['role'], self::IMPERSONATABLE_ROLES, true)
            || \is_admin_user($target)
            || (int) $target['id'] === (int) $actor['id']
        ) {
            return false;
        }

        // Attribute the audit entry to the real admin, not the target account.
        \log_activity(
            'impersonation.started',
            "Admin '{$actor['email']}' viewed the app as '{$target['email']}' ({$target['role']})"
        );

        $_SESSION[self::IMPERSONATOR_SESSION_KEY] = (int) $actor['id'];
        $_SESSION['user_id'] = (int) $target['id'];
        self::regenerateSessionId();
        self::rotateCsrfToken();

        return true;
    }

    /**
     * Restore the original admin account. The restore target comes only from
     * the server-side session; it can never be selected by the request.
     */
    public function stopImpersonation(): bool
    {
        if (!$this->isImpersonating()) {
            return false;
        }

        $impersonator = $this->impersonator();
        $viewedId = $this->id();
        $viewed = $this->user();
        if (!$impersonator) {
            // Fail closed: the stored admin is gone or no longer an admin.
            $this->logout();
            return false;
        }

        $_SESSION['user_id'] = (int) $impersonator['id'];
        unset($_SESSION[self::IMPERSONATOR_SESSION_KEY]);
        self::regenerateSessionId();
        self::rotateCsrfToken();

        if ($viewed) {
            \log_activity(
                'impersonation.stopped',
                "Admin '{$impersonator['email']}' stopped viewing the app as '{$viewed['email']}'"
            );
        } else {
            \log_activity(
                'impersonation.stopped',
                "Admin '{$impersonator['email']}' stopped viewing an unavailable account (user #{$viewedId})"
            );
        }

        return true;
    }

    public function login(string $email, string $password): bool
    {
        $user = Database::fetch(
            "SELECT id, name, email, phone, password, role, language FROM users WHERE email = ? AND archived_at IS NULL",
            [$email]
        );

        if (!$user || !password_verify($password, $user['password'])) {
            return false;
        }

        $user['password'] = self::rehashPasswordIfNeeded((int)$user['id'], $user['password'], $password);

        unset($_SESSION[self::IMPERSONATOR_SESSION_KEY]);
        $_SESSION['user_id'] = (int) $user['id'];
        self::regenerateSessionId();

        // A token issued before authentication must not survive the privilege
        // change; issue a fresh one for the logged-in session.
        self::rotateCsrfToken();

        if (!empty($user['language'])) {
            $_SESSION['_language'] = $user['language'];
        }

        return true;
    }

    /**
     * Refresh a stored hash when PASSWORD_DEFAULT's cost/algorithm changed.
     * Best-effort: failures are logged and the old hash is kept so login works.
     */
    public static function rehashPasswordIfNeeded(int $userId, string $hash, string $password): string
    {
        if (!password_needs_rehash($hash, PASSWORD_DEFAULT)) {
            return $hash;
        }

        $newHash = password_hash($password, PASSWORD_DEFAULT);
        try {
            Database::execute("UPDATE users SET password = ? WHERE id = ?", [$newHash, $userId]);
            return $newHash;
        } catch (\Throwable $e) {
            Logger::warning('Could not rehash password for user #' . $userId . ': ' . $e->getMessage());
            return $hash;
        }
    }

    public function logout(): void
    {
        unset(
            $_SESSION['user_id'],
            $_SESSION[self::IMPERSONATOR_SESSION_KEY],
            $_SESSION['_csrf_token']
        );
        self::regenerateSessionId();
    }

    public function mustChangePassword(): bool
    {
        $user = $this->user();
        return $user && (bool) $user['must_change_password'];
    }

    public function isStaff(): bool
    {
        $user = $this->user();
        return $user && in_array($user['role'], ['admin', 'landlord', 'property_manager', 'maintenance']);
    }

    private static function regenerateSessionId(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }

    private static function rotateCsrfToken(): void
    {
        unset($_SESSION['_csrf_token']);
        \csrf_token();
    }
}

<?php

declare(strict_types=1);

namespace App\Helpers;

use App\Models\User;
use Throwable;

/**
 * Session-backed authentication service.
 *
 * Only the user id is stored in the session; the user record itself is loaded
 * from the database (and cached for the current request) so deactivated or
 * deleted accounts lose access immediately.
 */
final class Auth
{
    private const SESSION_KEY = '_auth_user_id';
    private const ACTIVITY_KEY = '_auth_last_activity';
    private const INTENDED_KEY = '_intended_url';

    /** @var array<string, mixed>|false|null False means "checked, no user". */
    private static array|false|null $cachedUser = null;

    /**
     * Currently authenticated user, or null for guests.
     *
     * @return array<string, mixed>|null
     */
    public static function user(): ?array
    {
        if (self::$cachedUser !== null) {
            return self::$cachedUser === false ? null : self::$cachedUser;
        }

        $id = $_SESSION[self::SESSION_KEY] ?? null;

        if (!is_int($id) && !(is_string($id) && ctype_digit($id))) {
            self::$cachedUser = false;

            return null;
        }

        // Expire long-idle sessions server-side as well as via the cookie.
        $lifetime = max(1, (int) config('session.lifetime', 120)) * 60;
        $lastActivity = (int) ($_SESSION[self::ACTIVITY_KEY] ?? 0);

        if ($lastActivity > 0 && (time() - $lastActivity) > $lifetime) {
            self::clearSession();

            return null;
        }

        try {
            $user = (new User())->find((int) $id);
        } catch (Throwable) {
            // A database outage must not turn a public page into a 500.
            $user = null;
        }

        if ($user === null || (int) $user['is_active'] !== 1) {
            self::clearSession();

            return null;
        }

        $_SESSION[self::ACTIVITY_KEY] = time();
        self::$cachedUser = $user;

        return $user;
    }

    /** Whether a user is currently signed in. */
    public static function check(): bool
    {
        return self::user() !== null;
    }

    /** Whether the visitor is not signed in. */
    public static function guest(): bool
    {
        return !self::check();
    }

    /** Authenticated user id, or null for guests. */
    public static function id(): ?int
    {
        $user = self::user();

        return $user === null ? null : (int) $user['id'];
    }

    /** Authenticated user's role, or null for guests. */
    public static function role(): ?string
    {
        $user = self::user();

        return $user === null ? null : (string) $user['role'];
    }

    /** Authenticated display name, or null for guests. */
    public static function name(): ?string
    {
        $user = self::user();

        return $user === null ? null : (string) $user['full_name'];
    }

    /** Whether the current user holds at least one of the given roles. */
    public static function hasRole(string ...$roles): bool
    {
        $role = self::role();

        return $role !== null && in_array($role, $roles, true);
    }

    public static function isAdmin(): bool
    {
        return self::hasRole(User::ROLE_ADMIN);
    }

    public static function isStaff(): bool
    {
        return self::hasRole(User::ROLE_STAFF, User::ROLE_ADMIN);
    }

    /** Students and teachers are allowed to place orders. */
    public static function canOrder(): bool
    {
        return self::hasRole(User::ROLE_STUDENT, User::ROLE_TEACHER);
    }

    /**
     * Verify credentials against the database and start an authenticated
     * session on success. Returns false for every failure mode.
     *
     * @return array<string, mixed>|null The authenticated user on success.
     */
    public static function attempt(string $email, string $password): ?array
    {
        $user = (new User())->attempt($email, $password);

        if ($user === null) {
            return null;
        }

        self::login($user);

        return $user;
    }

    /**
     * Start an authenticated session for the given user.
     *
     * @param array<string, mixed> $user
     */
    public static function login(array $user): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            // Prevent session fixation by issuing a new id at privilege change.
            session_regenerate_id(true);
        }

        $_SESSION[self::SESSION_KEY] = (int) $user['id'];
        $_SESSION[self::ACTIVITY_KEY] = time();

        Sanitizer::rotateCsrf();
        self::$cachedUser = $user;
    }

    /**
     * End the authenticated session while keeping flash messages alive for the
     * redirect back to the login screen.
     */
    public static function logout(): void
    {
        $hadSession = session_status() === PHP_SESSION_ACTIVE;

        unset($_SESSION[self::SESSION_KEY], $_SESSION[self::ACTIVITY_KEY], $_SESSION[self::INTENDED_KEY]);

        if ($hadSession) {
            session_regenerate_id(true);
        }

        Sanitizer::rotateCsrf();
        self::$cachedUser = false;
    }

    /** Re-read the authenticated user from the database. */
    public static function refresh(): ?array
    {
        self::$cachedUser = null;

        return self::user();
    }

    /**
     * Remember where to send the visitor after a successful sign-in.
     * Only same-site absolute paths are accepted (no open redirects).
     */
    public static function setIntended(string $path): void
    {
        if (
            $path === ''
            || !str_starts_with($path, '/')
            || str_starts_with($path, '//')
            || str_contains($path, '\\')
        ) {
            return;
        }

        $_SESSION[self::INTENDED_KEY] = $path;
    }

    /** Pop the remembered destination, falling back to a safe default. */
    public static function pullIntended(string $default = '/'): string
    {
        $intended = $_SESSION[self::INTENDED_KEY] ?? null;
        unset($_SESSION[self::INTENDED_KEY]);

        if (
            !is_string($intended)
            || !str_starts_with($intended, '/')
            || str_starts_with($intended, '//')
            || str_contains($intended, '\\')
        ) {
            return $default;
        }

        return $intended;
    }

    /**
     * Landing page after login, chosen by role.
     *
     * Admins land on menu management, students and teachers on the live menu,
     * and staff on the kitchen queue.
     */
    public static function homePath(?string $role = null): string
    {
        return match ($role) {
            User::ROLE_ADMIN => '/admin/menu',
            User::ROLE_STAFF => '/staff/queue',
            User::ROLE_STUDENT, User::ROLE_TEACHER => '/menu',
            default => '/account',
        };
    }

    /**
     * Forget the authenticated identity without touching flash data.
     */
    private static function clearSession(): void
    {
        unset($_SESSION[self::SESSION_KEY], $_SESSION[self::ACTIVITY_KEY]);
        self::$cachedUser = false;
    }
}

<?php

declare(strict_types=1);

namespace App\Models;

use App\Helpers\Database;
use App\Helpers\Sanitizer;
use InvalidArgumentException;
use PDO;

/**
 * User persistence and credential handling.
 *
 * Passwords are always hashed with password_hash() and verified with
 * password_verify(); plaintext passwords are never stored or logged.
 */
final class User
{
    public const ROLE_STUDENT = 'student';
    public const ROLE_TEACHER = 'teacher';
    public const ROLE_STAFF = 'staff';
    public const ROLE_ADMIN = 'admin';

    /** Every role understood by the users.role column. */
    public const ROLES = [
        self::ROLE_STUDENT,
        self::ROLE_TEACHER,
        self::ROLE_STAFF,
        self::ROLE_ADMIN,
    ];

    /** Roles a visitor may choose during public registration. */
    public const REGISTERABLE_ROLES = [
        self::ROLE_STUDENT,
        self::ROLE_TEACHER,
    ];

    /**
     * A valid bcrypt hash used to keep failed-login timing consistent when the
     * supplied email does not exist (prevents user enumeration via timing).
     */
    private const DUMMY_HASH = '$2y$10$b2L2dj0eDcPvTj7Glk1ij.uWLMyXvVUHAbGaVPyiAyuiQjrnOAfQ.';

    private const PUBLIC_COLUMNS = 'id, full_name, email, role, is_active, last_login_at, created_at, updated_at';

    private ?PDO $pdo;

    /** Allow a PDO instance to be injected for tests; default to the singleton. */
    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo;
    }

    /**
     * Find a user by primary key, returning only non-sensitive columns.
     *
     * @return array<string, mixed>|null
     */
    public function find(int $id): ?array
    {
        $statement = $this->db()->prepare(
            'SELECT ' . self::PUBLIC_COLUMNS . ' FROM users WHERE id = :id LIMIT 1'
        );
        $statement->execute(['id' => $id]);

        $user = $statement->fetch();

        return is_array($user) ? $user : null;
    }

    /**
     * Find a user by email address (case-insensitive thanks to the utf8mb4
     * unicode collation).
     *
     * @return array<string, mixed>|null
     */
    public function findByEmail(string $email): ?array
    {
        $statement = $this->db()->prepare(
            'SELECT ' . self::PUBLIC_COLUMNS . ' FROM users WHERE email = :email LIMIT 1'
        );
        $statement->execute(['email' => Sanitizer::email($email)]);

        $user = $statement->fetch();

        return is_array($user) ? $user : null;
    }

    /** Whether an email address is already registered. */
    public function emailExists(string $email, ?int $exceptId = null): bool
    {
        $sql = 'SELECT 1 FROM users WHERE email = :email';
        $parameters = ['email' => Sanitizer::email($email)];

        if ($exceptId !== null) {
            $sql .= ' AND id <> :id';
            $parameters['id'] = $exceptId;
        }

        $statement = $this->db()->prepare($sql . ' LIMIT 1');
        $statement->execute($parameters);

        return $statement->fetchColumn() !== false;
    }

    /**
     * Verify credentials and return the public user record on success.
     *
     * A null result intentionally covers all failure modes (unknown email,
     * wrong password, disabled account) so callers do not leak which one
     * occurred. password_needs_rehash() upgrades legacy hashes transparently.
     *
     * @return array<string, mixed>|null
     */
    public function attempt(string $email, string $password): ?array
    {
        $statement = $this->db()->prepare(
            'SELECT id, full_name, email, password_hash, role, is_active, last_login_at, created_at, updated_at
             FROM users WHERE email = :email LIMIT 1'
        );
        $statement->execute(['email' => Sanitizer::email($email)]);

        $user = $statement->fetch();
        $hash = is_array($user) ? (string) $user['password_hash'] : self::DUMMY_HASH;
        $passwordMatches = password_verify($password, $hash);

        if (!is_array($user) || !$passwordMatches || (int) $user['is_active'] !== 1) {
            return null;
        }

        if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {
            $this->updatePassword((int) $user['id'], $password);
        }

        $this->touchLastLogin((int) $user['id']);
        $user['last_login_at'] = date('Y-m-d H:i:s');
        unset($user['password_hash']);

        return $user;
    }

    /**
     * Persist a new user with a securely hashed password.
     *
     * @return array<string, mixed> The freshly created public user record.
     *
     * @throws InvalidArgumentException for an unknown role
     */
    public function create(string $fullName, string $email, string $password, string $role): array
    {
        if (!self::isKnownRole($role)) {
            throw new InvalidArgumentException("Unknown user role [{$role}].");
        }

        $statement = $this->db()->prepare(
            'INSERT INTO users (full_name, email, password_hash, role, is_active)
             VALUES (:full_name, :email, :password_hash, :role, 1)'
        );
        $statement->execute([
            'full_name' => Sanitizer::text($fullName, 120),
            'email' => Sanitizer::email($email),
            'password_hash' => $this->hashPassword($password),
            'role' => $role,
        ]);

        $created = $this->find((int) $this->db()->lastInsertId());

        if ($created === null) {
            throw new \RuntimeException('The new user account could not be reloaded.');
        }

        return $created;
    }

    /** Replace a user's password with a fresh hash. */
    public function updatePassword(int $id, string $password): bool
    {
        $statement = $this->db()->prepare(
            'UPDATE users SET password_hash = :password_hash WHERE id = :id'
        );

        return $statement->execute([
            'password_hash' => $this->hashPassword($password),
            'id' => $id,
        ]);
    }

    /** Update the display name of an existing account. */
    public function updateProfile(int $id, string $fullName): bool
    {
        $statement = $this->db()->prepare(
            'UPDATE users SET full_name = :full_name WHERE id = :id'
        );

        return $statement->execute([
            'full_name' => Sanitizer::text($fullName, 120),
            'id' => $id,
        ]);
    }

    /** Record a successful sign-in timestamp. */
    public function touchLastLogin(int $id): void
    {
        $statement = $this->db()->prepare(
            'UPDATE users SET last_login_at = CURRENT_TIMESTAMP WHERE id = :id'
        );
        $statement->execute(['id' => $id]);
    }

    /** Whether a role is one of the four known values. */
    public static function isKnownRole(string $role): bool
    {
        return in_array($role, self::ROLES, true);
    }

    /** Human-readable label for badges and navigation. */
    public static function roleLabel(string $role): string
    {
        return match ($role) {
            self::ROLE_ADMIN => 'Administrator',
            self::ROLE_STAFF => 'Canteen staff',
            self::ROLE_TEACHER => 'Teacher',
            self::ROLE_STUDENT => 'Student',
            default => 'Member',
        };
    }

    /** Hash a plaintext password with PHP's current default algorithm. */
    private function hashPassword(string $password): string
    {
        return password_hash($password, PASSWORD_DEFAULT);
    }

    /** Lazily resolve the shared PDO connection. */
    private function db(): PDO
    {
        return $this->pdo ??= Database::connection();
    }
}

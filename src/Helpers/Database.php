<?php

declare(strict_types=1);

namespace App\Helpers;

use PDO;
use PDOException;
use RuntimeException;
use Throwable;

/**
 * Lazy PDO singleton.
 *
 * All model classes obtain their connection through Database::connection(),
 * which guarantees one connection per request and consistent PDO options
 * (exceptions on error, real prepared statements, associative fetches).
 */
final class Database
{
    private static ?PDO $instance = null;

    /**
     * Return the shared PDO connection, creating it on first use.
     */
    public static function connection(): PDO
    {
        if (self::$instance instanceof PDO) {
            return self::$instance;
        }

        $config = config('database', []);
        $dsn = self::buildDsn($config);

        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_STRINGIFY_FETCHES => false,
        ] + ($config['options'] ?? []);

        try {
            self::$instance = new PDO(
                $dsn,
                $config['username'] ?? null,
                $config['password'] ?? null,
                $options
            );
        } catch (PDOException $exception) {
            Logger::error('Database connection failed', [
                'driver' => $config['driver'] ?? 'unknown',
                'database' => $config['database'] ?? null,
                'error' => $exception->getMessage(),
            ]);

            throw new RuntimeException(
                'Unable to connect to the database. Check your .env credentials and that MySQL is running.',
                0,
                $exception
            );
        }

        // SQLite disables foreign-key enforcement per connection by default.
        // MySQL enforces constraints automatically; matching that behaviour
        // keeps the isolated SQLite test runs honest (cascades and SET NULL).
        if (strtolower((string) ($config['driver'] ?? 'mysql')) === 'sqlite') {
            self::$instance->exec('PRAGMA foreign_keys = ON');
        }

        return self::$instance;
    }

    /**
     * Run a callback inside a transaction, committing on success and rolling
     * back on any exception. Nested calls reuse the outer transaction.
     *
     * @template T
     * @param callable(PDO): T $callback
     * @return T
     */
    public static function transaction(callable $callback): mixed
    {
        $pdo = self::connection();
        $ownsTransaction = !$pdo->inTransaction();

        if ($ownsTransaction) {
            $pdo->beginTransaction();
        }

        try {
            $result = $callback($pdo);

            if ($ownsTransaction) {
                $pdo->commit();
            }

            return $result;
        } catch (Throwable $exception) {
            if ($ownsTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }

            throw $exception;
        }
    }

    /**
     * Check whether a working connection can be established. Used by the
     * system self-check screens; failures are swallowed on purpose.
     */
    public static function isConnected(): bool
    {
        try {
            self::connection()->query('SELECT 1');

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /** Close the connection and forget the singleton (mainly for tests). */
    public static function disconnect(): void
    {
        self::$instance = null;
    }

    /**
     * Build a driver-specific DSN from the config array.
     *
     * @param array<string, mixed> $config
     */
    private static function buildDsn(array $config): string
    {
        $driver = strtolower((string) ($config['driver'] ?? 'mysql'));

        return match ($driver) {
            'sqlite' => 'sqlite:' . ($config['sqlite_path'] ?? ':memory:'),
            'mysql' => sprintf(
                'mysql:host=%s;port=%d;dbname=%s;charset=%s',
                $config['host'] ?? '127.0.0.1',
                (int) ($config['port'] ?? 3306),
                $config['database'] ?? 'canteen_db',
                $config['charset'] ?? 'utf8mb4'
            ),
            default => throw new RuntimeException("Unsupported database driver [{$driver}]."),
        };
    }
}

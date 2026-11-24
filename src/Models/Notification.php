<?php

declare(strict_types=1);

namespace App\Models;

use App\Helpers\Database;
use App\Helpers\Sanitizer;
use PDO;
use Throwable;

/**
 * Per-account notification inbox.
 *
 * Updates are queued here as they happen (new pre-orders and order status
 * changes). The header bell shows unread waiting updates and the dropdown
 * keeps the account's history until notifications are explicitly marked read.
 */
final class Notification
{
    public const TYPE_ORDER = 'order';
    public const TYPE_STAFF = 'staff';
    public const TYPE_UPDATE = 'update';

    private ?PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo;
    }

    /**
     * Recent notifications for one account, newest first.
     *
     * @return list<array<string, mixed>>
     */
    public function forUser(int $userId, int $limit = 100): array
    {
        if ($userId < 1) {
            return [];
        }

        $statement = $this->db()->prepare(
            'SELECT id, user_id, type, title, message, is_read, created_at
             FROM notifications
             WHERE user_id = :user_id
             ORDER BY created_at DESC, id DESC
             LIMIT :limit'
        );
        $statement->bindValue('user_id', $userId, PDO::PARAM_INT);
        $statement->bindValue('limit', max(1, min(200, $limit)), PDO::PARAM_INT);
        $statement->execute();

        $rows = [];

        foreach ($statement->fetchAll() as $row) {
            $rows[] = [
                'id' => (int) $row['id'],
                'type' => (string) $row['type'],
                'title' => (string) $row['title'],
                'message' => (string) ($row['message'] ?? ''),
                'is_read' => (bool) $row['is_read'],
                'created_at' => (string) $row['created_at'],
            ];
        }

        return $rows;
    }

    /** Number of unread notifications for the bell badge. */
    public function countForUser(int $userId): int
    {
        if ($userId < 1) {
            return 0;
        }

        $statement = $this->db()->prepare(
            'SELECT COUNT(*) FROM notifications WHERE user_id = :user_id AND is_read = 0'
        );
        $statement->execute(['user_id' => $userId]);

        return (int) $statement->fetchColumn();
    }

    /** Mark every update for one account as read. */
    public function markAllReadForUser(int $userId): int
    {
        if ($userId < 1) {
            return 0;
        }

        $statement = $this->db()->prepare(
            'UPDATE notifications SET is_read = 1 WHERE user_id = :user_id AND is_read = 0'
        );
        $statement->execute(['user_id' => $userId]);

        return $statement->rowCount();
    }

    /** Mark one notification as read only when it belongs to this account. */
    public function markReadForUser(int $notificationId, int $userId): bool
    {
        if ($notificationId < 1 || $userId < 1) {
            return false;
        }

        $statement = $this->db()->prepare(
            'UPDATE notifications SET is_read = 1
             WHERE id = :id AND user_id = :user_id'
        );
        $statement->execute([
            'id' => $notificationId,
            'user_id' => $userId,
        ]);

        return $statement->rowCount() > 0;
    }

    /** Queue one notification for a single account (never throws). */
    public function push(int $userId, string $title, string $message = '', string $type = self::TYPE_UPDATE): void
    {
        if ($userId < 1) {
            return;
        }

        $title = Sanitizer::text($title, 150);
        $message = Sanitizer::text($message, 500);

        if ($title === '') {
            return;
        }

        try {
            $statement = $this->db()->prepare(
                'INSERT INTO notifications (user_id, type, title, message)
                 VALUES (:user_id, :type, :title, :message)'
            );
            $statement->execute([
                'user_id' => $userId,
                'type' => in_array($type, [self::TYPE_ORDER, self::TYPE_STAFF, self::TYPE_UPDATE], true)
                    ? $type
                    : self::TYPE_UPDATE,
                'title' => $title,
                'message' => $message !== '' ? $message : null,
            ]);
        } catch (Throwable $exception) {
            // A missing/failed notification write must never break the action
            // (checkout or status change) that produced the update.
            \App\Helpers\Logger::error('Notification could not be queued: {error}', ['error' => $exception->getMessage()]);
        }
    }

    /**
     * Queue the same notification for every active account with one of the
     * given roles. Used for "a new order just came in" staff updates.
     *
     * @param list<string> $roles
     */
    public function pushToRoles(array $roles, string $title, string $message = '', string $type = self::TYPE_UPDATE): void
    {
        $roles = array_values(array_filter($roles, static fn (mixed $role): bool => is_string($role) && $role !== ''));

        if ($roles === []) {
            return;
        }

        $placeholders = [];
        $parameters = [];

        foreach ($roles as $index => $role) {
            $key = 'role_' . $index;
            $placeholders[] = ':' . $key;
            $parameters[$key] = $role;
        }

        try {
            $statement = $this->db()->prepare(
                'SELECT id FROM users
                 WHERE is_active = 1 AND role IN (' . implode(', ', $placeholders) . ')'
            );
            $statement->execute($parameters);

            foreach ($statement->fetchAll() as $row) {
                $this->push((int) $row['id'], $title, $message, $type);
            }
        } catch (Throwable $exception) {
            \App\Helpers\Logger::error('Role notifications could not be queued: {error}', ['error' => $exception->getMessage()]);
        }
    }

    private function db(): PDO
    {
        return $this->pdo ??= Database::connection();
    }
}

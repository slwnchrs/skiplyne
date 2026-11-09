<?php

declare(strict_types=1);

namespace App\Models;

use App\Helpers\Sanitizer;
use DateTimeImmutable;
use InvalidArgumentException;
use PDO;
use Throwable;

/**
 * Per-item, per-day stock control.
 *
 * Stock rows are unique on (menu_item_id, inventory_date). Saving a stock
 * limit preserves portions that have already been sold: only the unsold
 * balance is recalculated, so an admin editing the limit mid-service cannot
 * accidentally put sold food back on the shelf.
 *
 * Deductions use a single conditional UPDATE (`stock_remaining >= quantity`)
 * so two concurrent orders can never oversell the same portion.
 */
final class Inventory
{
    /** Upper bound protects the unsigned INT columns from overflow. */
    private const MAX_STOCK = 100000;
    private const MAX_THRESHOLD = 1000;
    private const DEFAULT_THRESHOLD = 5;

    private ?PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo;
    }

    /**
     * Normalise an admin-supplied date to Y-m-d, falling back to today for
     * malformed values (e.g. 2026-02-31, which DateTime would silently roll).
     */
    public static function normaliseDate(mixed $date): string
    {
        $fallback = date('Y-m-d');

        if (!is_string($date)) {
            return $fallback;
        }

        $date = trim($date);

        if ($date === '') {
            return $fallback;
        }

        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        $errors = DateTimeImmutable::getLastErrors();

        if (
            $parsed === false
            || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))
            || $parsed->format('Y-m-d') !== $date
        ) {
            return $fallback;
        }

        return $date;
    }

    /**
     * Return all stock rows for a date keyed by menu item id.
     *
     * @return array<int, array<string, mixed>>
     */
    public function forDate(string $date): array
    {
        $date = self::normaliseDate($date);

        $statement = $this->db()->prepare(
            'SELECT id, menu_item_id, inventory_date, stock_total, stock_remaining,
                    low_stock_threshold, created_at, updated_at
             FROM daily_inventory
             WHERE inventory_date = :inventory_date
             ORDER BY menu_item_id ASC'
        );
        $statement->execute(['inventory_date' => $date]);

        $rows = [];

        foreach ($statement->fetchAll() as $row) {
            $hydrated = $this->hydrate($row);
            $rows[(int) $hydrated['menu_item_id']] = $hydrated;
        }

        return $rows;
    }

    /**
     * Find the stock row for one item and date.
     *
     * @return array<string, mixed>|null
     */
    public function forItem(int $menuItemId, string $date): ?array
    {
        $statement = $this->db()->prepare(
            'SELECT id, menu_item_id, inventory_date, stock_total, stock_remaining,
                    low_stock_threshold, created_at, updated_at
             FROM daily_inventory
             WHERE menu_item_id = :menu_item_id AND inventory_date = :inventory_date
             LIMIT 1'
        );
        $statement->execute([
            'menu_item_id' => $menuItemId,
            'inventory_date' => self::normaliseDate($date),
        ]);

        $row = $statement->fetch();

        return is_array($row) ? $this->hydrate($row) : null;
    }

    /**
     * Create or update the stock limit for one item.
     *
     * @return array<string, mixed> The saved stock row.
     *
     * @throws InvalidArgumentException when the menu item does not exist
     */
    public function setStock(int $menuItemId, string $date, int $total, ?int $threshold = null): array
    {
        $date = self::normaliseDate($date);
        $total = max(0, min(self::MAX_STOCK, $total));

        $saved = $this->transaction(function (PDO $pdo) use ($menuItemId, $date, $total, $threshold): void {
            $this->applyStock($pdo, $menuItemId, $date, $total, $threshold);
        });

        $row = $this->forItem($menuItemId, $date);

        if ($row === null) {
            throw new \RuntimeException('The inventory row could not be reloaded.');
        }

        return $row;
    }

    /**
     * Save many stock limits in one transaction.
     *
     * Values that are not valid non-negative integers are skipped rather than
     * silently coerced to zero, so a malformed row cannot wipe out stock.
     *
     * @param array<int|string, mixed> $stockTotals  item id => stock limit
     * @param array<int|string, mixed> $thresholds   item id => low-stock threshold
     * @return int Number of rows written
     */
    public function bulkSetStock(string $date, array $stockTotals, array $thresholds = []): int
    {
        $date = self::normaliseDate($date);

        return $this->transaction(function (PDO $pdo) use ($date, $stockTotals, $thresholds): int {
            $written = 0;

            foreach ($stockTotals as $itemId => $rawTotal) {
                $itemId = Sanitizer::int($itemId, 1);

                if ($itemId === null) {
                    continue;
                }

                $total = Sanitizer::int($rawTotal, 0, self::MAX_STOCK);

                if ($total === null) {
                    continue;
                }

                $rawThreshold = $thresholds[$itemId] ?? null;
                $threshold = $rawThreshold === null || $rawThreshold === ''
                    ? null
                    : Sanitizer::int($rawThreshold, 0, self::MAX_THRESHOLD);

                $this->applyStock($pdo, $itemId, $date, $total, $threshold);
                $written++;
            }

            return $written;
        });
    }

    /**
     * Atomically reserve portions for an order.
     *
     * Returns true only when the conditional UPDATE changed a row, which means
     * the inventory row exists and had at least $quantity remaining.
     */
    public function deduct(int $menuItemId, string $date, int $quantity): bool
    {
        if ($quantity <= 0) {
            return false;
        }

        $statement = $this->db()->prepare(
            'UPDATE daily_inventory
             SET stock_remaining = stock_remaining - :quantity
             WHERE menu_item_id = :menu_item_id
               AND inventory_date = :inventory_date
               AND stock_remaining >= :quantity_check'
        );

        $statement->execute([
            'quantity' => $quantity,
            'menu_item_id' => $menuItemId,
            'inventory_date' => self::normaliseDate($date),
            'quantity_check' => $quantity,
        ]);

        return $statement->rowCount() === 1;
    }

    /**
     * Return portions to stock (used when an order is cancelled).
     *
     * The balance is capped at stock_total so a double release cannot inflate
     * availability beyond what was prepared for the day.
     */
    public function release(int $menuItemId, string $date, int $quantity): bool
    {
        if ($quantity <= 0) {
            return false;
        }

        $statement = $this->db()->prepare(
            'UPDATE daily_inventory
             SET stock_remaining = CASE
                    WHEN stock_remaining + :quantity > stock_total THEN stock_total
                    ELSE stock_remaining + :quantity_calc
                 END
             WHERE menu_item_id = :menu_item_id
               AND inventory_date = :inventory_date'
        );

        $statement->execute([
            'quantity' => $quantity,
            'quantity_calc' => $quantity,
            'menu_item_id' => $menuItemId,
            'inventory_date' => self::normaliseDate($date),
        ]);

        return $statement->rowCount() === 1;
    }

    /**
     * Aggregate stock figures for the admin dashboard header.
     *
     * @return array{tracked_items: int, total_stock: int, remaining_stock: int, sold_out: int, low_stock: int}
     */
    public function summary(string $date): array
    {
        $statement = $this->db()->prepare(
            'SELECT COUNT(*) AS tracked_items,
                    COALESCE(SUM(stock_total), 0) AS total_stock,
                    COALESCE(SUM(stock_remaining), 0) AS remaining_stock,
                    COALESCE(SUM(CASE WHEN stock_remaining = 0 THEN 1 ELSE 0 END), 0) AS sold_out,
                    COALESCE(SUM(CASE WHEN stock_remaining > 0
                                       AND stock_remaining <= low_stock_threshold
                                  THEN 1 ELSE 0 END), 0) AS low_stock
             FROM daily_inventory
             WHERE inventory_date = :inventory_date'
        );
        $statement->execute(['inventory_date' => self::normaliseDate($date)]);

        $row = $statement->fetch() ?: [];

        return [
            'tracked_items' => (int) ($row['tracked_items'] ?? 0),
            'total_stock' => (int) ($row['total_stock'] ?? 0),
            'remaining_stock' => (int) ($row['remaining_stock'] ?? 0),
            'sold_out' => (int) ($row['sold_out'] ?? 0),
            'low_stock' => (int) ($row['low_stock'] ?? 0),
        ];
    }

    /**
     * Insert or update one row inside an existing transaction.
     *
     * @throws InvalidArgumentException when the menu item does not exist
     */
    private function applyStock(PDO $pdo, int $menuItemId, string $date, int $total, ?int $threshold): void
    {
        $exists = $pdo->prepare('SELECT 1 FROM menu_items WHERE id = :id LIMIT 1');
        $exists->execute(['id' => $menuItemId]);

        if ($exists->fetchColumn() === false) {
            throw new InvalidArgumentException('Cannot set stock for an unknown menu item.');
        }

        $sql = 'SELECT stock_total, stock_remaining, low_stock_threshold
                FROM daily_inventory
                WHERE menu_item_id = :menu_item_id AND inventory_date = :inventory_date
                LIMIT 1';

        // MySQL needs an explicit row lock to serialise concurrent admin edits.
        if ($this->driver($pdo) === 'mysql') {
            $sql .= ' FOR UPDATE';
        }

        $select = $pdo->prepare($sql);
        $select->execute([
            'menu_item_id' => $menuItemId,
            'inventory_date' => $date,
        ]);
        $existing = $select->fetch();

        $threshold = $threshold === null
            ? (is_array($existing) ? (int) $existing['low_stock_threshold'] : self::DEFAULT_THRESHOLD)
            : max(0, min(self::MAX_THRESHOLD, $threshold));

        if (is_array($existing)) {
            $consumed = max(0, (int) $existing['stock_total'] - (int) $existing['stock_remaining']);
            $remaining = max(0, $total - $consumed);

            $update = $pdo->prepare(
                'UPDATE daily_inventory
                 SET stock_total = :stock_total,
                     stock_remaining = :stock_remaining,
                     low_stock_threshold = :low_stock_threshold
                 WHERE menu_item_id = :menu_item_id AND inventory_date = :inventory_date'
            );
            $update->execute([
                'stock_total' => $total,
                'stock_remaining' => $remaining,
                'low_stock_threshold' => $threshold,
                'menu_item_id' => $menuItemId,
                'inventory_date' => $date,
            ]);

            return;
        }

        $insert = $pdo->prepare(
            'INSERT INTO daily_inventory
                (menu_item_id, inventory_date, stock_total, stock_remaining, low_stock_threshold)
             VALUES
                (:menu_item_id, :inventory_date, :stock_total, :stock_remaining, :low_stock_threshold)'
        );
        $insert->execute([
            'menu_item_id' => $menuItemId,
            'inventory_date' => $date,
            'stock_total' => $total,
            'stock_remaining' => $total,
            'low_stock_threshold' => $threshold,
        ]);
    }

    /** Run a callback transactionally, reusing an existing transaction. */
    private function transaction(callable $callback): mixed
    {
        $pdo = $this->db();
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

    /** Current PDO driver name (mysql, sqlite, ...). */
    private function driver(PDO $pdo): string
    {
        return strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function hydrate(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['menu_item_id'] = (int) $row['menu_item_id'];
        $row['stock_total'] = (int) $row['stock_total'];
        $row['stock_remaining'] = (int) $row['stock_remaining'];
        $row['low_stock_threshold'] = (int) $row['low_stock_threshold'];

        return $row;
    }

    /** Lazily resolve the shared PDO connection. */
    private function db(): PDO
    {
        return $this->pdo ??= \App\Helpers\Database::connection();
    }
}

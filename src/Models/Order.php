<?php

declare(strict_types=1);

namespace App\Models;

use App\Helpers\Database;
use App\Helpers\Sanitizer;
use DateTimeImmutable;
use InvalidArgumentException;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Order persistence and the checkout transaction.
 *
 * The browser owns the cart, but it is never trusted: every line is reloaded
 * from the menu catalogue and priced from the database inside one transaction.
 * Stock is reserved on the menu item with a conditional
 * UPDATE so two simultaneous checkouts cannot sell the same portion twice.
 *
 * order_items keeps a name/price snapshot so later menu edits never rewrite a
 * past receipt.
 */
final class Order
{
    /** Base localStorage key; each signed-in account gets its own suffix. */
    public const CART_STORAGE_KEY = 'skipline.cart.v1';

    /** Payment options offered at checkout. */
    public const PAYMENT_CASH = 'cash';
    public const PAYMENT_CASHLESS = 'cashless';
    public const PAYMENT_METHODS = [self::PAYMENT_CASH, self::PAYMENT_CASHLESS];

    /** Each pickup window lasts this many minutes (see config/app.php). */
    public const PICKUP_SLOT_COUNT = 8;

    public const STATUS_PENDING = 'pending';
    public const STATUS_PREPARING = 'preparing';
    public const STATUS_READY = 'ready_for_pickup';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_CANCELLED = 'cancelled';

    /** Statuses in the order they move through the kitchen. */
    public const STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_PREPARING,
        self::STATUS_READY,
        self::STATUS_COMPLETED,
        self::STATUS_CANCELLED,
    ];

    private const STATUS_LABELS = [
        self::STATUS_PENDING => 'Pending',
        self::STATUS_PREPARING => 'Preparing',
        self::STATUS_READY => 'Ready for pickup',
        self::STATUS_COMPLETED => 'Completed',
        self::STATUS_CANCELLED => 'Cancelled',
    ];

    /** Tone names map to the shared .badge--* classes in the layout. */
    private const STATUS_TONES = [
        self::STATUS_PENDING => 'warning',
        self::STATUS_PREPARING => 'neutral',
        self::STATUS_READY => 'success',
        self::STATUS_COMPLETED => 'success',
        self::STATUS_CANCELLED => 'danger',
    ];

    /**
     * Allowed kitchen transitions.
     *
     * Orders move forward only. Cancelling is allowed while the order is still
     * pending or being prepared; once it is ready for pickup the food has been
     * plated and only handover remains. Stock is returned on cancellation.
     *
     * @var array<string, list<string>>
     */
    private const TRANSITIONS = [
        self::STATUS_PENDING => [self::STATUS_PREPARING, self::STATUS_CANCELLED],
        self::STATUS_PREPARING => [self::STATUS_READY, self::STATUS_CANCELLED],
        self::STATUS_READY => [self::STATUS_COMPLETED],
        self::STATUS_COMPLETED => [],
        self::STATUS_CANCELLED => [],
    ];

    private ?PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo;
    }

    /**
     * Per-account cart storage key. Keeping carts separate prevents one user's
     * invoice from mixing with another's when accounts share a browser.
     */
    public static function cartStorageKey(int $userId): string
    {
        return self::CART_STORAGE_KEY . ($userId > 0 ? '.' . $userId : '.guest');
    }

    /**
     * Generate the pickup slots offered at checkout.
     *
     * Slots start at the next boundary after "now" and repeat every
     * app.canteen.pickup_slot_minutes minutes. The exact values returned here
     * are the only ones the checkout endpoint accepts.
     *
     * @return list<array{value: string, label: string, date: string, time: string}>
     */
    public static function pickupSlots(?DateTimeImmutable $now = null): array
    {
        $minutes = max(5, (int) config('app.canteen.pickup_slot_minutes', 15));
        $interval = $minutes * 60;
        $now = $now ?? new DateTimeImmutable('now');
        $timezone = $now->getTimezone();
        $first = (intdiv($now->getTimestamp(), $interval) + 1) * $interval;

        $slots = [];

        for ($index = 0; $index < self::PICKUP_SLOT_COUNT; $index++) {
            $slot = (new DateTimeImmutable('@' . ($first + $index * $interval)))->setTimezone($timezone);
            $today = $slot->format('Y-m-d') === $now->format('Y-m-d');

            $slots[] = [
                'value' => $slot->format('Y-m-d H:i:s'),
                'label' => $slot->format($today ? 'g:i A' : 'D j M, g:i A'),
                'date' => $slot->format('Y-m-d'),
                'time' => $slot->format('H:i'),
            ];
        }

        return $slots;
    }

    /**
     * Place an order atomically.
     *
     * @param array<int|string, mixed> $lines  menu item id => quantity
     * @return array<string, mixed> The stored order with its line items.
     *
     * Pickup time is intentionally not collected here: it is stamped when staff
     * hand the order over and print the invoice.
     *
     * @throws InvalidArgumentException for empty carts, unavailable items,
     *                                  invalid payment methods and stock conflicts
     */
    public function create(
        int $userId,
        array $lines,
        string $paymentMethod = self::PAYMENT_CASH,
        ?string $notes = null
    ): array {
        $lines = $this->normaliseLines($lines);

        if ($userId <= 0) {
            throw new InvalidArgumentException('You need to be signed in to place an order.');
        }

        if ($lines === []) {
            throw new InvalidArgumentException('Your cart is empty. Add something from the menu first.');
        }

        $maxItems = max(1, (int) config('app.canteen.max_items_per_order', 20));
        $totalQuantity = array_sum($lines);

        if (count($lines) > $maxItems || $totalQuantity > $maxItems) {
            throw new InvalidArgumentException(
                'This order is over the ' . $maxItems . '-item limit. Please reduce the quantities and try again.'
            );
        }

        if (!in_array($paymentMethod, self::PAYMENT_METHODS, true)) {
            throw new InvalidArgumentException('Choose a valid mode of payment.');
        }

        $notes = Sanitizer::text($notes ?? '', 500);
        $date = date('Y-m-d');

        return $this->transaction(function (PDO $pdo) use ($userId, $lines, $paymentMethod, $notes): array {
            $items = $this->lockItems($pdo, array_keys($lines));

            $prepared = [];
            $subtotal = 0.0;
            $itemCount = 0;
            $itemsModel = new MenuItem($pdo);

            foreach ($lines as $itemId => $quantity) {
                $item = $items[$itemId] ?? null;

                if ($item === null) {
                    throw new InvalidArgumentException(
                        'One of the items in your cart is no longer available today. Please review your cart.'
                    );
                }

                if (!(bool) $item['is_active'] || ($item['category_id'] !== null && !(bool) $item['category_active'])) {
                    throw new InvalidArgumentException(
                        '“' . $item['name'] . '” is no longer on the menu. Please remove it from your cart.'
                    );
                }

                $stock = (int) $item['stock_remaining'];

                if ($stock <= 0) {
                    throw new InvalidArgumentException(
                        '“' . $item['name'] . '” just sold out. Please remove it from your cart.'
                    );
                }

                if ($quantity > $stock) {
                    throw new InvalidArgumentException(
                        'Only ' . $stock . ' × “' . $item['name'] . '” left today. Please reduce the quantity.'
                    );
                }

                if (!$itemsModel->deduct((int) $item['id'], $quantity)) {
                    throw new InvalidArgumentException(
                        'Stock for “' . $item['name'] . '” changed while you were checking out. Please try again.'
                    );
                }

                $price = round((float) $item['price'], 2);
                $lineTotal = round($price * $quantity, 2);

                $prepared[] = [
                    'menu_item_id' => (int) $item['id'],
                    'item_name' => (string) $item['name'],
                    'quantity' => $quantity,
                    'price_at_purchase' => $price,
                    'line_total' => $lineTotal,
                ];

                $subtotal = round($subtotal + $lineTotal, 2);
                $itemCount += $quantity;
            }

            $orderNumber = $this->allocateOrderNumber($pdo);

            $insert = $pdo->prepare(
                'INSERT INTO orders
                    (order_number, user_id, pickup_time, payment_method, status,
                     item_count, subtotal, total_amount, notes)
                 VALUES
                    (:order_number, :user_id, NULL, :payment_method, :status,
                     :item_count, :subtotal, :total_amount, :notes)'
            );
            $insert->execute([
                'order_number' => $orderNumber,
                'user_id' => $userId,
                'payment_method' => $paymentMethod,
                'status' => self::STATUS_PENDING,
                'item_count' => $itemCount,
                'subtotal' => $subtotal,
                'total_amount' => $subtotal,
                'notes' => $notes !== '' ? $notes : null,
            ]);

            $orderId = (int) $pdo->lastInsertId();

            $insertLine = $pdo->prepare(
                'INSERT INTO order_items
                    (order_id, menu_item_id, item_name, quantity, price_at_purchase, line_total)
                 VALUES
                    (:order_id, :menu_item_id, :item_name, :quantity, :price_at_purchase, :line_total)'
            );

            foreach ($prepared as $line) {
                $insertLine->execute([
                    'order_id' => $orderId,
                    'menu_item_id' => $line['menu_item_id'],
                    'item_name' => $line['item_name'],
                    'quantity' => $line['quantity'],
                    'price_at_purchase' => $line['price_at_purchase'],
                    'line_total' => $line['line_total'],
                ]);
            }

            return $this->findForUser($orderId, $userId, $pdo)
                ?? throw new RuntimeException('The new order could not be reloaded.');
        });
    }

    /**
     * Orders that still need kitchen attention, soonest placed first.
     *
     * Served (completed) and cancelled orders are deliberately excluded: once
     * a ticket is handed over it leaves the board. The receipt remains in the
     * customer's history and the admin dashboard links to its invoice.
     *
     * @return list<array<string, mixed>>
     */
    public function queue(int $limit = 100): array
    {
        $statement = $this->db()->prepare(
            'SELECT o.id, o.order_number, o.user_id, o.pickup_time, o.payment_method, o.status,
                    o.item_count, o.subtotal, o.total_amount, o.notes,
                    o.placed_at, o.updated_at,
                    u.full_name AS customer_name, u.role AS customer_role
             FROM orders o
             INNER JOIN users u ON u.id = o.user_id
             WHERE o.status IN (:pending, :preparing, :ready)
             ORDER BY o.placed_at ASC, o.id ASC
             LIMIT :limit'
        );
        $statement->bindValue('pending', self::STATUS_PENDING);
        $statement->bindValue('preparing', self::STATUS_PREPARING);
        $statement->bindValue('ready', self::STATUS_READY);
        $statement->bindValue('limit', max(1, min(200, $limit)), PDO::PARAM_INT);
        $statement->execute();

        $orders = array_map($this->hydrateOrder(...), $statement->fetchAll());
        $items = $this->itemsForOrders(array_column($orders, 'id'));

        foreach ($orders as &$order) {
            $order['items'] = $items[$order['id']] ?? [];
            $order['customer_role_label'] = User::roleLabel((string) $order['customer_role']);

            // Pickup time is only recorded at handover, so the queue sorts by
            // when the order was placed instead of a promised pickup slot.
            $order['minutes_to_pickup'] = null;
        }
        unset($order);

        return $orders;
    }

    /**
     * Headline counts for the kitchen dashboard.
     *
     * @return array{pending: int, preparing: int, ready: int, active: int}
     */
    public function queueSummary(): array
    {
        $statement = $this->db()->prepare(
            'SELECT status, COUNT(*) AS total
             FROM orders
             WHERE status IN (:pending, :preparing, :ready)
             GROUP BY status'
        );
        $statement->execute([
            'pending' => self::STATUS_PENDING,
            'preparing' => self::STATUS_PREPARING,
            'ready' => self::STATUS_READY,
        ]);

        $summary = [
            'pending' => 0,
            'preparing' => 0,
            'ready' => 0,
            'active' => 0,
        ];

        foreach ($statement->fetchAll() as $row) {
            $status = (string) $row['status'];
            $count = (int) $row['total'];

            if (array_key_exists($status, $summary)) {
                $summary[$status] = $count;
                $summary['active'] += $count;
            }
        }

        return $summary;
    }

    /**
     * Headline figures for the admin dashboard on one calendar day.
     *
     * Revenue ignores cancelled orders so the figure reflects money actually
     * taken. "Active" is the live kitchen backlog across all service dates,
     * which is what staff still have to work through.
     *
     * @return array{today_orders: int, today_revenue: float, active_orders: int}
     */
    public function dashboardStats(?string $date = null): array
    {
        $start = ($date ?? date('Y-m-d')) . ' 00:00:00';
        $end = (new DateTimeImmutable($start))->modify('+1 day')->format('Y-m-d H:i:s');

        $statement = $this->db()->prepare(
            'SELECT COUNT(*) AS order_count,
                    COALESCE(SUM(CASE WHEN status <> :cancelled THEN total_amount ELSE 0 END), 0) AS revenue
             FROM orders
             WHERE placed_at >= :start AND placed_at < :end'
        );
        $statement->execute([
            'cancelled' => self::STATUS_CANCELLED,
            'start' => $start,
            'end' => $end,
        ]);

        $row = $statement->fetch() ?: [];

        return [
            'today_orders' => (int) ($row['order_count'] ?? 0),
            'today_revenue' => (float) ($row['revenue'] ?? 0),
            'active_orders' => $this->queueSummary()['active'],
        ];
    }

    /**
     * Daily order/revenue totals for the admin graph.
     *
     * @return list<array{date: string, label: string, orders: int, revenue: float}>
     */
    public function salesTrend(int $days = 7): array
    {
        $days = max(2, min(31, $days));
        $start = (new DateTimeImmutable('today'))->modify('-' . ($days - 1) . ' days')->format('Y-m-d');

        $statement = $this->db()->prepare(
            'SELECT DATE(placed_at) AS sale_date,
                    COUNT(*) AS order_count,
                    COALESCE(SUM(CASE WHEN status <> :cancelled THEN total_amount ELSE 0 END), 0) AS revenue
             FROM orders
             WHERE placed_at >= :start
             GROUP BY DATE(placed_at)
             ORDER BY sale_date ASC'
        );
        $statement->execute([
            'cancelled' => self::STATUS_CANCELLED,
            'start' => $start . ' 00:00:00',
        ]);

        $rows = [];
        foreach ($statement->fetchAll() as $row) {
            $rows[(string) $row['sale_date']] = [
                'orders' => (int) $row['order_count'],
                'revenue' => (float) $row['revenue'],
            ];
        }

        $trend = [];
        for ($offset = 0; $offset < $days; $offset++) {
            $date = (new DateTimeImmutable('today'))->modify('-' . ($days - 1 - $offset) . ' days');
            $key = $date->format('Y-m-d');
            $trend[] = [
                'date' => $key,
                'label' => $date->format('D j M'),
                'orders' => $rows[$key]['orders'] ?? 0,
                'revenue' => round((float) ($rows[$key]['revenue'] ?? 0), 2),
            ];
        }

        return $trend;
    }

    /**
     * Orders placed on one calendar day, newest first (admin dashboard).
     *
     * @return list<array<string, mixed>>
     */
    public function todayOrders(?string $date = null, int $limit = 50): array
    {
        $start = ($date ?? date('Y-m-d')) . ' 00:00:00';
        $end = (new DateTimeImmutable($start))->modify('+1 day')->format('Y-m-d H:i:s');

        $statement = $this->db()->prepare(
            'SELECT o.id, o.order_number, o.user_id, o.pickup_time, o.payment_method, o.status,
                    o.item_count, o.subtotal, o.total_amount, o.notes,
                    o.placed_at, o.updated_at,
                    u.full_name AS customer_name, u.role AS customer_role
             FROM orders o
             INNER JOIN users u ON u.id = o.user_id
             WHERE o.placed_at >= :start AND o.placed_at < :end
             ORDER BY o.placed_at DESC, o.id DESC
             LIMIT :limit'
        );
        $statement->bindValue('start', $start);
        $statement->bindValue('end', $end);
        $statement->bindValue('limit', max(1, min(200, $limit)), PDO::PARAM_INT);
        $statement->execute();

        return array_map($this->hydrateOrder(...), $statement->fetchAll());
    }

    /**
     * Find one order and its lines regardless of owner (staff view).
     *
     * @return array<string, mixed>|null
     */
    public function find(int $orderId, ?PDO $pdo = null): ?array
    {
        $statement = ($pdo ?? $this->db())->prepare(
            'SELECT o.id, o.order_number, o.user_id, o.pickup_time, o.status, o.item_count, o.subtotal,
                    o.total_amount, o.notes, o.payment_method, o.placed_at, o.updated_at,
                    u.full_name AS customer_name
             FROM orders o
             INNER JOIN users u ON u.id = o.user_id
             WHERE o.id = :id
             LIMIT 1'
        );
        $statement->execute(['id' => $orderId]);

        $row = $statement->fetch();

        if (!is_array($row)) {
            return null;
        }

        $order = $this->hydrateOrder($row);
        $order['items'] = $this->items($orderId, $pdo);

        return $order;
    }

    /**
     * Minimal status snapshot for the customer's polling endpoint.
     *
     * The user id is part of the WHERE clause so the poll cannot be used to
     * watch somebody else's order.
     *
     * @return array<string, mixed>|null
     */
    public function statusForUser(int $orderId, int $userId): ?array
    {
        $statement = $this->db()->prepare(
            'SELECT id, order_number, user_id, pickup_time, status, item_count, subtotal,
                    total_amount, notes, payment_method, placed_at, updated_at
             FROM orders
             WHERE id = :id AND user_id = :user_id
             LIMIT 1'
        );
        $statement->execute([
            'id' => $orderId,
            'user_id' => $userId,
        ]);

        $row = $statement->fetch();

        if (!is_array($row)) {
            return null;
        }

        $order = $this->hydrateOrder($row);
        $order['is_final'] = self::isFinal((string) $order['status']);
        $order['is_cancelled'] = $order['status'] === self::STATUS_CANCELLED;

        return $order;
    }

    /**
     * Move an order to a new status atomically.
     *
     * The conditional UPDATE (`WHERE status = :from`) acts as an optimistic
     * lock: two staff members tapping at the same time can only win once.
     *
     * Customers pass their user id and an expected source status so a cancel
     * can only touch their own order while it is still pending, even if staff
     * are moving it at the same moment.
     *
     * @return array<string, mixed>|null The updated order, or null if missing.
     *
     * @throws InvalidArgumentException when the target status or transition is invalid
     */
    public function transition(
        int $orderId,
        string $targetStatus,
        ?int $userId = null,
        ?string $expectedFrom = null
    ): ?array {
        if ($orderId < 1) {
            return null;
        }

        if (!in_array($targetStatus, self::STATUSES, true)) {
            throw new InvalidArgumentException('That order status is not recognised.');
        }

        return $this->transaction(function (PDO $pdo) use ($orderId, $targetStatus, $userId, $expectedFrom): ?array {
            $sql = 'SELECT id, order_number, user_id, pickup_time, status, item_count, subtotal,
                           total_amount, notes, payment_method, placed_at, updated_at
                    FROM orders
                    WHERE id = :id';
            $parameters = ['id' => $orderId];

            if ($userId !== null && $userId > 0) {
                $sql .= ' AND user_id = :user_id';
                $parameters['user_id'] = $userId;
            }

            $sql .= ' LIMIT 1';

            // Lock the row so the read/validate/update sequence is serialised.
            if ($this->driver($pdo) === 'mysql') {
                $sql .= ' FOR UPDATE';
            }

            $select = $pdo->prepare($sql);
            $select->execute($parameters);
            $row = $select->fetch();

            if (!is_array($row)) {
                return null;
            }

            $from = (string) $row['status'];

            if ($expectedFrom !== null && $from !== $expectedFrom) {
                throw new InvalidArgumentException(
                    'Order ' . $row['order_number'] . ' is '
                    . mb_strtolower(self::statusLabel($from)) . ' now and can no longer be cancelled.'
                );
            }

            if ($from === $targetStatus) {
                $order = $this->hydrateOrder($row);
                $order['items'] = $this->itemsForOrders([$orderId], $pdo)[$orderId] ?? [];
                $order['previous_status'] = $from;
                $order['changed'] = false;

                return $order;
            }

            if (!self::canTransition($from, $targetStatus)) {
                throw new InvalidArgumentException(
                    'Order ' . $row['order_number'] . ' cannot move from '
                    . self::statusLabel($from) . ' to ' . self::statusLabel($targetStatus) . '.'
                );
            }

            // The actual pickup time is stamped at handover, never at checkout.
            $updateSql = 'UPDATE orders
                          SET status = :status,
                              pickup_time = CASE WHEN :target = :completed THEN CURRENT_TIMESTAMP ELSE pickup_time END,
                              updated_at = CURRENT_TIMESTAMP
                          WHERE id = :id AND status = :current_status';
            $updateParameters = [
                'status' => $targetStatus,
                'target' => $targetStatus,
                'completed' => self::STATUS_COMPLETED,
                'id' => $orderId,
                'current_status' => $from,
            ];

            if ($userId !== null && $userId > 0) {
                $updateSql .= ' AND user_id = :user_id';
                $updateParameters['user_id'] = $userId;
            }

            $update = $pdo->prepare($updateSql);
            $update->execute($updateParameters);

            if ($update->rowCount() !== 1) {
                throw new InvalidArgumentException(
                    'That order changed while you were updating it. Refresh the queue and try again.'
                );
            }

            if ($targetStatus === self::STATUS_CANCELLED) {
                $this->releaseStock($pdo, $row);
            }

            $order = ($userId !== null && $userId > 0
                ? $this->findForUser($orderId, $userId, $pdo)
                : $this->find($orderId, $pdo))
                ?? throw new RuntimeException('The updated order could not be reloaded.');

            $order['previous_status'] = $from;
            $order['changed'] = true;

            return $order;
        });
    }

    /**
     * Cancel an order placed by this customer while it is still pending.
     *
     * Ownership and the pending state are checked inside the same locked
     * transaction that returns the reserved stock.
     *
     * @return array<string, mixed>|null Null when the order is not the caller's.
     *
     * @throws InvalidArgumentException when the order has already moved on
     */
    public function cancelForUser(int $orderId, int $userId): ?array
    {
        return $this->transition($orderId, self::STATUS_CANCELLED, $userId, self::STATUS_PENDING);
    }

    /**
     * Allowed actions from a status (empty when the order is final).
     *
     * @return list<string>
     */
    public static function transitions(string $status): array
    {
        return self::TRANSITIONS[$status] ?? [];
    }

    /** Whether a status is final and no longer needs kitchen work. */
    public static function isFinal(string $status): bool
    {
        return $status === self::STATUS_COMPLETED || $status === self::STATUS_CANCELLED;
    }

    /** Whether moving from one status to another is permitted. */
    public static function canTransition(string $from, string $to): bool
    {
        return in_array($to, self::transitions($from), true);
    }

    /**
     * Order history for one customer, newest first.
     *
     * @return list<array<string, mixed>>
     */
    public function forUser(int $userId, int $limit = 100): array
    {
        $statement = $this->db()->prepare(
            'SELECT id, order_number, user_id, pickup_time, status, item_count, subtotal,
                    total_amount, notes, payment_method, placed_at, updated_at
             FROM orders
             WHERE user_id = :user_id
             ORDER BY placed_at DESC, id DESC
             LIMIT :limit'
        );
        $statement->bindValue('user_id', $userId, PDO::PARAM_INT);
        $statement->bindValue('limit', max(1, min(500, $limit)), PDO::PARAM_INT);
        $statement->execute();

        return array_map($this->hydrateOrder(...), $statement->fetchAll());
    }

    /**
     * Remove completed and cancelled orders from one user's history.
     *
     * Active orders stay in the kitchen queue and retain their stock
     * reservations.
     */
    public function clearHistoryForUser(int $userId): int
    {
        $statement = $this->db()->prepare(
            'DELETE FROM orders
             WHERE user_id = :user_id
               AND status IN (:completed, :cancelled)'
        );
        $statement->execute([
            'user_id' => $userId,
            'completed' => self::STATUS_COMPLETED,
            'cancelled' => self::STATUS_CANCELLED,
        ]);

        return $statement->rowCount();
    }

    /**
     * Find one order and its line items, scoped to its owner.
     *
     * The user id is part of the WHERE clause so a guessed order id can never
     * expose somebody else's receipt.
     *
     * @return array<string, mixed>|null
     */
    public function findForUser(int $orderId, int $userId, ?PDO $pdo = null): ?array
    {
        $statement = ($pdo ?? $this->db())->prepare(
            'SELECT id, order_number, user_id, pickup_time, status, item_count, subtotal,
                    total_amount, notes, payment_method, placed_at, updated_at
             FROM orders
             WHERE id = :id AND user_id = :user_id
             LIMIT 1'
        );
        $statement->execute([
            'id' => $orderId,
            'user_id' => $userId,
        ]);

        $row = $statement->fetch();

        if (!is_array($row)) {
            return null;
        }

        $order = $this->hydrateOrder($row);
        $order['items'] = $this->items($orderId, $pdo);

        return $order;
    }

    /**
     * Line item snapshots for an order.
     *
     * @return list<array<string, mixed>>
     */
    public function items(int $orderId, ?PDO $pdo = null): array
    {
        $statement = ($pdo ?? $this->db())->prepare(
            'SELECT id, order_id, menu_item_id, item_name, quantity, price_at_purchase, line_total
             FROM order_items
             WHERE order_id = :order_id
             ORDER BY id ASC'
        );
        $statement->execute(['order_id' => $orderId]);

        return array_map($this->hydrateLine(...), $statement->fetchAll());
    }

    /**
     * Line item snapshots for several orders in one query.
     *
     * Avoids an N+1 query problem when the kitchen queue renders dozens of
     * cards at once.
     *
     * @param list<int|string> $orderIds
     * @return array<int, list<array<string, mixed>>> Keyed by order id.
     */
    public function itemsForOrders(array $orderIds, ?PDO $pdo = null): array
    {
        $ids = array_values(array_unique(array_filter(
            array_map(static fn (mixed $id): int => (int) $id, $orderIds),
            static fn (int $id): bool => $id > 0
        )));

        if ($ids === []) {
            return [];
        }

        $parameters = [];
        $placeholders = [];

        foreach ($ids as $index => $id) {
            $key = 'order_' . $index;
            $placeholders[] = ':' . $key;
            $parameters[$key] = $id;
        }

        $statement = ($pdo ?? $this->db())->prepare(
            'SELECT id, order_id, menu_item_id, item_name, quantity, price_at_purchase, line_total
             FROM order_items
             WHERE order_id IN (' . implode(', ', $placeholders) . ')
             ORDER BY order_id ASC, id ASC'
        );
        $statement->execute($parameters);

        $grouped = [];

        foreach ($statement->fetchAll() as $row) {
            $orderId = (int) $row['order_id'];
            $grouped[$orderId][] = $this->hydrateLine($row);
        }

        return $grouped;
    }

    /**
     * Aggregate figures for the history header.
     *
     * @return array{total_orders: int, active_orders: int, clearable_orders: int, total_spent: float}
     */
    public function summaryForUser(int $userId): array
    {
        $statement = $this->db()->prepare(
            'SELECT COUNT(*) AS total_orders,
                    COALESCE(SUM(CASE WHEN status IN (:pending, :preparing, :ready) THEN 1 ELSE 0 END), 0) AS active_orders,
                    COALESCE(SUM(CASE WHEN status IN (:completed, :cancelled_count) THEN 1 ELSE 0 END), 0) AS clearable_orders,
                    COALESCE(SUM(CASE WHEN status <> :cancelled THEN total_amount ELSE 0 END), 0) AS total_spent
             FROM orders
             WHERE user_id = :user_id'
        );
        $statement->execute([
            'pending' => self::STATUS_PENDING,
            'preparing' => self::STATUS_PREPARING,
            'ready' => self::STATUS_READY,
            'completed' => self::STATUS_COMPLETED,
            'cancelled_count' => self::STATUS_CANCELLED,
            'cancelled' => self::STATUS_CANCELLED,
            'user_id' => $userId,
        ]);

        $row = $statement->fetch() ?: [];

        return [
            'total_orders' => (int) ($row['total_orders'] ?? 0),
            'active_orders' => (int) ($row['active_orders'] ?? 0),
            'clearable_orders' => (int) ($row['clearable_orders'] ?? 0),
            'total_spent' => round((float) ($row['total_spent'] ?? 0), 2),
        ];
    }

    /** Human-readable label for an order status. */
    public static function statusLabel(string $status): string
    {
        return self::STATUS_LABELS[$status] ?? 'Pending';
    }

    /** Shared badge tone for an order status. */
    public static function statusTone(string $status): string
    {
        return self::STATUS_TONES[$status] ?? 'neutral';
    }

    /**
     * Load and lock the requested menu rows with their on-item stock.
     *
     * @param list<int|string> $itemIds
     * @return array<int, array<string, mixed>> Keyed by menu item id.
     */
    private function lockItems(PDO $pdo, array $itemIds): array
    {
        $parameters = [];
        $placeholders = [];

        foreach (array_values($itemIds) as $index => $itemId) {
            $key = 'item_' . $index;
            $placeholders[] = ':' . $key;
            $parameters[$key] = (int) $itemId;
        }

        if ($placeholders === []) {
            return [];
        }

        $sql = 'SELECT mi.id, mi.name, mi.price, mi.is_active, mi.category_id,
                       c.name AS category_name, c.is_active AS category_active,
                       mi.stock_remaining
                FROM menu_items mi
                LEFT JOIN categories c ON c.id = mi.category_id
                WHERE mi.id IN (' . implode(', ', $placeholders) . ')';

        // MySQL needs an explicit lock so the stock read and the later
        // conditional deduction are serialised against concurrent checkouts.
        if ($this->driver($pdo) === 'mysql') {
            $sql .= ' FOR UPDATE';
        }

        $statement = $pdo->prepare($sql);
        $statement->execute($parameters);

        $items = [];

        foreach ($statement->fetchAll() as $row) {
            $row['id'] = (int) $row['id'];
            $row['category_id'] = $row['category_id'] === null ? null : (int) $row['category_id'];
            $row['is_active'] = (int) $row['is_active'] === 1;
            $row['category_active'] = $row['category_active'] === null
                ? true
                : (int) $row['category_active'] === 1;
            $row['price'] = (float) $row['price'];
            $row['stock_remaining'] = (int) $row['stock_remaining'];

            $items[$row['id']] = $row;
        }

        return $items;
    }

    /**
     * Normalise the id => quantity map sent by the cart form.
     *
     * Invalid keys and quantities are ignored, duplicates are summed, and each
     * line is capped so a forged form cannot request an absurd quantity.
     *
     * @param array<int|string, mixed> $lines
     * @return array<int, int>
     */
    private function normaliseLines(array $lines): array
    {
        $normalised = [];

        foreach ($lines as $itemId => $quantity) {
            $itemId = Sanitizer::int($itemId);
            $quantity = Sanitizer::int($quantity);

            if ($itemId === null || $itemId < 1) {
                continue;
            }

            if ($quantity === null || $quantity < 1 || $quantity > 99) {
                continue;
            }

            $normalised[$itemId] = ($normalised[$itemId] ?? 0) + $quantity;
        }

        return $normalised;
    }

    /** Generate a collision-free, human-readable order number. */
    private function allocateOrderNumber(PDO $pdo): string
    {
        $prefix = 'SL-' . date('ymd') . '-';
        $check = $pdo->prepare('SELECT 1 FROM orders WHERE order_number = :order_number LIMIT 1');

        for ($attempt = 0; $attempt < 10; $attempt++) {
            $candidate = $prefix . strtoupper(bin2hex(random_bytes(3)));
            $check->execute(['order_number' => $candidate]);

            if ($check->fetchColumn() === false) {
                return $candidate;
            }
        }

        throw new RuntimeException('Unable to allocate an order number.');
    }

    /**
     * Return every line to its menu item when an order is cancelled.
     *
     * Protected by the transition guard so the same order cannot return
     * portions twice.
     *
     * @param array<string, mixed> $order Locked order row before the update.
     */
    private function releaseStock(PDO $pdo, array $order): void
    {
        $orderId = (int) $order['id'];
        $items = new MenuItem($pdo);

        foreach ($this->itemsForOrders([$orderId], $pdo)[$orderId] ?? [] as $line) {
            $menuItemId = $line['menu_item_id'] ?? null;

            if ($menuItemId !== null) {
                $items->release((int) $menuItemId, (int) $line['quantity']);
            }
        }
    }

    /**
     * Normalise one order_items row for the API and views.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function hydrateLine(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['order_id'] = (int) $row['order_id'];
        $row['menu_item_id'] = $row['menu_item_id'] === null ? null : (int) $row['menu_item_id'];
        $row['quantity'] = (int) $row['quantity'];
        $row['price_at_purchase'] = (float) $row['price_at_purchase'];
        $row['line_total'] = (float) $row['line_total'];

        return $row;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function hydrateOrder(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['user_id'] = (int) $row['user_id'];
        $row['item_count'] = (int) $row['item_count'];
        $row['subtotal'] = (float) $row['subtotal'];
        $row['total_amount'] = (float) $row['total_amount'];
        $row['status_label'] = self::statusLabel((string) $row['status']);
        $row['status_tone'] = self::statusTone((string) $row['status']);

        return $row;
    }

    /** Current PDO driver name (mysql, sqlite, ...). */
    private function driver(PDO $pdo): string
    {
        return strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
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

    /** Lazily resolve the shared PDO connection. */
    private function db(): PDO
    {
        return $this->pdo ??= Database::connection();
    }
}

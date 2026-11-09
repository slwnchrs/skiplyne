<?php
/**
 * Kitchen queue cards.
 *
 * Rendered both inside views/staff/kitchen_queue.php and by the queue JSON feed
 * (StaffController::data), so the initial page and every refresh share exactly
 * the same markup.
 *
 * @var list<array<string, mixed>> $orders
 */

use App\Models\Order;

$pickupRelative = static function (mixed $minutes): array {
    if (!is_int($minutes)) {
        return ['Pickup time unavailable', 'later'];
    }

    if ($minutes < 0) {
        $late = abs($minutes);

        return ['Overdue by ' . $late . ' min', 'late'];
    }

    if ($minutes === 0) {
        return ['Due now', 'soon'];
    }

    if ($minutes <= 10) {
        return ['Due in ' . $minutes . ' min', 'soon'];
    }

    if ($minutes < 60) {
        return ['Due in ' . $minutes . ' min', 'later'];
    }

    $hours = intdiv($minutes, 60);
    $rest = $minutes % 60;

    return ['Due in ' . $hours . 'h' . ($rest > 0 ? ' ' . $rest . 'm' : ''), 'later'];
};

$actionFor = static function (string $status): array {
    return match ($status) {
        Order::STATUS_PREPARING => ['Start preparing', 'kitchen-action--preparing', null],
        Order::STATUS_READY => ['Mark ready', 'kitchen-action--ready', null],
        Order::STATUS_COMPLETED => ['Complete handover', 'kitchen-action--complete', null],
        Order::STATUS_CANCELLED => [
            'Cancel order',
            'kitchen-action--cancel',
            'Cancel this order and return its stock? This cannot be undone.',
        ],
        default => [Order::statusLabel($status), '', null],
    };
};
?>

<?php if ($orders === []): ?>
    <div class="kitchen-empty" data-filter-empty>
        <span class="kitchen-empty__icon" aria-hidden="true">&#10003;</span>
        <h2>All caught up</h2>
        <p>No orders are waiting right now. New orders appear here automatically.</p>
    </div>
<?php else: ?>
    <div class="kitchen-grid">
        <?php foreach ($orders as $order): ?>
            <?php
            $status = (string) $order['status'];
            $items = is_array($order['items'] ?? null) ? $order['items'] : [];
            $pickupTimestamp = is_string($order['pickup_time'] ?? null) ? strtotime($order['pickup_time']) : false;
            [$pickupLabel, $pickupTone] = $pickupRelative($order['minutes_to_pickup'] ?? null);
            $pickupTime = $pickupTimestamp === false ? '—' : date('g:i A', $pickupTimestamp);
            $placedTime = is_string($order['placed_at'] ?? null) && strtotime($order['placed_at']) !== false
                ? date('g:i A', strtotime($order['placed_at']))
                : '—';
            ?>
            <article
                class="kitchen-card kitchen-card--<?= e($status) ?>"
                data-order-card
                data-order-id="<?= e((string) $order['id']) ?>"
                data-status="<?= e($status) ?>"
                data-status-url="<?= e(url('staff/orders/' . $order['id'] . '/status')) ?>"
                data-pickup-at="<?= e((string) ($order['pickup_time'] ?? '')) ?>"
                aria-labelledby="kitchen-order-<?= e((string) $order['id']) ?>"
            >
                <header class="kitchen-card__head">
                    <div>
                        <p class="kitchen-card__number">#<?= e((string) $order['order_number']) ?></p>
                        <h2 id="kitchen-order-<?= e((string) $order['id']) ?>">
                            <?= e((string) $order['customer_name']) ?>
                        </h2>
                        <p class="kitchen-card__meta">
                            <?= e((string) $order['customer_role_label']) ?>
                            &middot; placed <?= e($placedTime) ?>
                        </p>
                    </div>
                    <span class="badge badge--<?= e((string) $order['status_tone']) ?>" data-order-badge>
                        <?= e((string) $order['status_label']) ?>
                    </span>
                </header>

                <p class="kitchen-card__pickup kitchen-card__pickup--<?= e($pickupTone) ?>">
                    <span class="kitchen-card__clock" aria-hidden="true">&#128337;</span>
                    <span>
                        <strong>Pickup <?= e($pickupTime) ?></strong>
                        <small><?= e($pickupLabel) ?></small>
                    </span>
                </p>

                <ul class="kitchen-items" aria-label="Items in this order">
                    <?php foreach ($items as $line): ?>
                        <li>
                            <span class="kitchen-items__qty"><?= e((string) $line['quantity']) ?>&times;</span>
                            <span class="kitchen-items__name"><?= e((string) $line['item_name']) ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>

                <?php if (!empty($order['notes'])): ?>
                    <p class="kitchen-notes">
                        <strong>Note:</strong> <?= nl2br(e((string) $order['notes'])) ?>
                    </p>
                <?php endif; ?>

                <footer class="kitchen-card__actions">
                    <?php foreach (Order::transitions($status) as $target): ?>
                        <?php [$label, $class, $confirm] = $actionFor($target); ?>
                        <button
                            type="button"
                            class="btn kitchen-action <?= e($class) ?>"
                            data-order-action
                            data-status="<?= e($target) ?>"
                            <?= $confirm === null ? '' : 'data-confirm="' . e($confirm) . '"' ?>
                        >
                            <?= e($label) ?>
                        </button>
                    <?php endforeach; ?>
                </footer>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

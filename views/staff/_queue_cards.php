<?php
/**
 * Kitchen queue tickets.
 *
 * Rendered both inside views/staff/kitchen_queue.php and by the queue JSON feed
 * (StaffController::data), so the initial page and every refresh share exactly
 * the same markup. There are no phase columns any more: just cards.
 *
 * @var list<array<string, mixed>> $orders
 */

use App\Models\Order;

$actionFor = static function (string $status): array {
    return match ($status) {
        Order::STATUS_PREPARING => ['Start Preparing', 'kitchen-action--preparing', 'Start preparing this order? The kitchen will begin cooking it now.'],
        Order::STATUS_READY => ['Mark Ready', 'kitchen-action--ready', 'Mark this order ready for pickup? Customers will be told to collect it.'],
        Order::STATUS_COMPLETED => ['Complete Pickup', 'kitchen-action--complete', 'Complete this pickup? This records the handover and closes the order.'],
        Order::STATUS_CANCELLED => [
            'Cancel',
            'kitchen-action--cancel',
            'Cancel this order and return its stock? This cannot be undone.',
        ],
        default => [Order::statusLabel($status), '', null],
    };
};

$formatTime = static function (mixed $value): string {
    if (!is_string($value) || trim($value) === '') {
        return '—';
    }

    $timestamp = strtotime($value);

    return $timestamp === false ? '—' : date('g:i A', $timestamp);
};
?>
<div class="kitchen-card-grid">
    <?php if ($orders === []): ?>
        <p class="kitchen-column__empty">No tickets here right now.</p>
    <?php endif; ?>

    <?php foreach ($orders as $order): ?>
        <?php
        $status = (string) $order['status'];
        $items = is_array($order['items'] ?? null) ? $order['items'] : [];
        ?>
        <article
            class="kitchen-card kitchen-card--<?= e($status) ?>"
            data-order-card
            data-order-id="<?= e((string) $order['id']) ?>"
            data-status="<?= e($status) ?>"
            data-status-url="<?= e(url('staff/orders/' . $order['id'] . '/status')) ?>"
            aria-labelledby="kitchen-order-<?= e((string) $order['id']) ?>"
        >
            <header class="kitchen-card__head">
                <div class="kitchen-card__identity">
                    <p class="kitchen-card__number">#<?= e((string) $order['order_number']) ?></p>
                    <h3 id="kitchen-order-<?= e((string) $order['id']) ?>">
                        <?= e((string) $order['customer_name']) ?>
                    </h3>
                    <p class="kitchen-card__meta">
                        <span>Placed <?= e($formatTime($order['placed_at'] ?? null)) ?></span>
                        <span class="kitchen-card__payment">
                            <?= ($order['payment_method'] ?? 'cash') === 'cashless' ? 'Cashless (QR)' : 'Cash' ?>
                        </span>
                    </p>
                </div>
                <span class="badge badge--<?= e((string) $order['status_tone']) ?>" data-order-badge>
                    <?= e((string) $order['status_label']) ?>
                </span>
            </header>

            <details
                class="kitchen-order-details"
                data-order-details
                data-order-id="<?= e((string) $order['id']) ?>"
            >
                <summary class="kitchen-order-details__summary">
                    <span>View full order</span>
                    <small><?= e((string) count($items)) ?> item<?= count($items) === 1 ? '' : 's' ?></small>
                </summary>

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
            </details>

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

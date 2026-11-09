<?php
/**
 * Student / teacher order history.
 *
 * @var list<array<string, mixed>> $orders
 * @var array{total_orders: int, active_orders: int, total_spent: float} $summary
 */

use App\Models\Order;

$formatWhen = static function (mixed $value, string $format = 'j M Y, g:i A'): string {
    if (!is_string($value) || trim($value) === '') {
        return '—';
    }

    $timestamp = strtotime($value);

    return $timestamp === false ? '—' : date($format, $timestamp);
};
?>
<div class="container">
    <header class="page-head">
        <div>
            <p class="eyebrow">
                <span class="eyebrow__dot" aria-hidden="true"></span>
                Order history
            </p>
            <h1>Your receipts</h1>
            <p class="page-head__lede">
                Every order you place is kept here with its pickup time, kitchen status
                and the exact prices you paid.
            </p>
        </div>
        <div class="page-head__actions">
            <a class="btn btn--primary" href="<?= e(url('menu')) ?>">Order lunch</a>
            <a class="btn btn--ghost" href="<?= e(url('cart')) ?>">Open cart</a>
        </div>
    </header>

    <dl class="history-summary">
        <div>
            <dt>Orders placed</dt>
            <dd><?= e((string) $summary['total_orders']) ?></dd>
        </div>
        <div>
            <dt>In the kitchen</dt>
            <dd><?= e((string) $summary['active_orders']) ?></dd>
        </div>
        <div>
            <dt>Total spent</dt>
            <dd><?= e(money($summary['total_spent'])) ?></dd>
        </div>
    </dl>

    <?php if ($orders === []): ?>
        <section class="panel history-empty" aria-labelledby="history-empty-heading">
            <span class="history-empty__icon" aria-hidden="true">&#129379;</span>
            <h2 id="history-empty-heading">No orders yet</h2>
            <p class="muted">
                When you place your first order it will appear here with a receipt you
                can open any time.
            </p>
            <a class="btn btn--primary" href="<?= e(url('menu')) ?>">Browse today&rsquo;s menu</a>
        </section>
    <?php else: ?>
        <div class="order-list">
            <?php foreach ($orders as $order): ?>
                <article class="order-card">
                    <div class="order-card__head">
                        <div>
                            <p class="order-card__number"><?= e((string) $order['order_number']) ?></p>
                            <h2>
                                <?= e((string) $order['item_count']) ?>
                                item<?= (int) $order['item_count'] === 1 ? '' : 's' ?>
                                &middot; <?= e(money($order['total_amount'])) ?>
                            </h2>
                        </div>
                        <span class="badge badge--<?= e((string) $order['status_tone']) ?>">
                            <?= e((string) $order['status_label']) ?>
                        </span>
                    </div>

                    <dl class="order-card__facts">
                        <div>
                            <dt>Placed</dt>
                            <dd><?= e($formatWhen($order['placed_at'] ?? null)) ?></dd>
                        </div>
                        <div>
                            <dt>Pickup</dt>
                            <dd><?= e($formatWhen($order['pickup_time'] ?? null)) ?></dd>
                        </div>
                        <div>
                            <dt>Total</dt>
                            <dd><?= e(money($order['total_amount'])) ?></dd>
                        </div>
                    </dl>

                    <div class="order-card__actions">
                        <a class="btn btn--ghost btn--sm" href="<?= e(url('orders/' . $order['id'])) ?>">
                            View receipt
                        </a>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

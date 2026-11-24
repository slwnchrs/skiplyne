<?php
/**
 * Student / teacher order history.
 *
 * @var list<array<string, mixed>> $orders
 * @var array{total_orders: int, active_orders: int, total_spent: float} $summary
 * @var string $accountName
 */

use App\Helpers\Sanitizer;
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
                Receipts for <?= e($accountName) ?>. Every pre-order you place is kept here with its kitchen status, collection time
                and the exact prices you paid.
            </p>
        </div>
        <div class="page-head__actions">
            <a class="btn btn--primary" href="<?= e(url('menu')) ?>">Order lunch</a>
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
                When you place your first pre-order it will appear here with a receipt you
                can open any time.
            </p>
            <a class="btn btn--primary" href="<?= e(url('menu')) ?>">Browse today&rsquo;s menu</a>
        </section>
    <?php else: ?>
        <section class="panel" aria-labelledby="history-table-heading">
            <div class="panel__head">
                <div>
                    <p class="panel__eyebrow">Receipts</p>
                    <h2 id="history-table-heading">All orders</h2>
                </div>
                <span class="badge badge--neutral"><?= e((string) count($orders)) ?> total</span>
            </div>

            <div class="table-wrap">
                <table class="receipt-table history-table">
                    <thead>
                        <tr>
                            <th scope="col">Order ID</th>
                            <th scope="col">Collected</th>
                            <th scope="col">Items</th>
                            <th scope="col">Total</th>
                            <th scope="col">Status</th>
                            <th scope="col"><span class="sr-only">Receipt</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($orders as $order): ?>
                            <tr>
                                <td>
                                    <strong class="history-table__number"><?= e((string) $order['order_number']) ?></strong>
                                    <span class="history-table__date"><?= e($formatWhen($order['placed_at'] ?? null)) ?></span>
                                </td>
                                <td><?= empty($order['pickup_time']) ? '<span class="muted">&mdash;</span>' : e($formatWhen($order['pickup_time'])) ?></td>
                                <td>
                                    <?= e((string) $order['item_count']) ?>
                                    item<?= (int) $order['item_count'] === 1 ? '' : 's' ?>
                                </td>
                                <td><strong><?= e(money($order['total_amount'])) ?></strong></td>
                                <td>
                                    <span class="badge badge--<?= e((string) $order['status_tone']) ?>">
                                        <?= e((string) $order['status_label']) ?>
                                    </span>
                                </td>
                                <td class="history-table__action">
                                    <div class="table-actions">
                                        <a class="btn btn--ghost btn--sm" href="<?= e(url('orders/' . $order['id'])) ?>">
                                            View receipt
                                        </a>
                                        <?php if ($order['status'] === Order::STATUS_PENDING): ?>
                                            <form
                                                method="post"
                                                action="<?= e(url('orders/' . $order['id'] . '/cancel')) ?>"
                                                onsubmit="return confirm('Cancel this order? Reserved stock will be returned.');"
                                            >
                                                <?= Sanitizer::csrfField() ?>
                                                <button class="btn btn--danger btn--sm" type="submit">Cancel</button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    <?php endif; ?>
</div>

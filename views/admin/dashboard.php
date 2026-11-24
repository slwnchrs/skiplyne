<?php
/**
 * Admin daily dashboard.
 *
 * @var array<string, mixed>       $stats
 * @var list<array<string, mixed>> $recentOrders
 * @var list<array{date: string, label: string, orders: int, revenue: float}> $trend
 * @var array<string, mixed>|null  $shift
 * @var string|null                $qrImage
 * @var string                     $today
 */

use App\Helpers\Sanitizer;
use App\Models\Order;

$stats = $stats ?? [];
$recentOrders = $recentOrders ?? ($orders ?? []);
$trend = $trend ?? [];
$shift = $shift ?? null;
$qrImage = $qrImage ?? null;
$today = $today ?? date('Y-m-d');

$todayOrders = (int) ($stats['today_orders'] ?? $stats['orders_today'] ?? $stats['total_orders'] ?? 0);
$todayRevenue = (float) ($stats['today_revenue'] ?? $stats['revenue_today'] ?? $stats['total_revenue'] ?? 0);

$formatWhen = static function (mixed $value, string $format = 'g:i A'): string {
    if (!is_string($value) || trim($value) === '') {
        return '—';
    }

    $timestamp = strtotime($value);

    return $timestamp === false ? '—' : date($format, $timestamp);
};

$asInputValue = static function (mixed $value): string {
    if (!is_string($value) || trim($value) === '') {
        return '';
    }

    $timestamp = strtotime($value);

    return $timestamp === false ? '' : date('Y-m-d\TH:i', $timestamp);
};

$maxOrders = 1;
foreach ($trend as $day) {
    $maxOrders = max($maxOrders, (int) $day['orders']);
}

$qrUrl = $qrImage !== null && $qrImage !== '' ? media_url($qrImage) : null;
?>
<div class="container admin-shell">
    <header class="page-head admin-head">
        <div>
            <h1>Dashboard</h1>
            <p class="page-head__lede">
                A quick read on <?= e(date('l, j F Y', strtotime($today))) ?>: orders placed,
                revenue taken and how the service is trending.
            </p>
        </div>
    </header>

    <div class="kpi-grid kpi-grid--two">
        <article class="kpi-card">
            <span class="kpi-card__icon" aria-hidden="true">&#128203;</span>
            <p class="kpi-card__label">Today&rsquo;s Orders</p>
            <p class="kpi-card__value"><?= e((string) $todayOrders) ?></p>
            <p class="kpi-card__hint">Pre-orders placed today</p>
        </article>

        <article class="kpi-card kpi-card--accent">
            <span class="kpi-card__icon" aria-hidden="true">&#128176;</span>
            <p class="kpi-card__label">Today&rsquo;s Revenue</p>
            <p class="kpi-card__value"><?= e(money($todayRevenue)) ?></p>
            <p class="kpi-card__hint">Confirmed and paid orders</p>
        </article>
    </div>

    <section class="panel admin-graph" aria-labelledby="sales-graph-heading">
        <div class="panel__head">
            <div>
                <p class="panel__eyebrow">Last 7 days</p>
                <h2 id="sales-graph-heading">Sales overview</h2>
            </div>
            <span class="badge badge--neutral">Orders per day</span>
        </div>

        <?php if ($trend === []): ?>
            <p class="admin-empty">No order data to chart yet.</p>
        <?php else: ?>
            <div class="sales-chart" role="img" aria-label="Orders placed over the last seven days">
                <?php foreach ($trend as $day): ?>
                    <?php $height = max(3, (int) round(((int) $day['orders'] / $maxOrders) * 100)); ?>
                    <div class="sales-chart__column" title="<?= e($day['label']) ?>: <?= e((string) $day['orders']) ?> orders, <?= e(money($day['revenue'])) ?>">
                        <span class="sales-chart__value"><?= e((string) $day['orders']) ?></span>
                        <div class="sales-chart__bar" style="height: <?= e((string) $height) ?>%"></div>
                        <span class="sales-chart__label"><?= e($day['label']) ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <div class="admin-split">
        <section class="panel" aria-labelledby="shift-heading">
            <div class="panel__head">
                <div>
                    <p class="panel__eyebrow">Service record</p>
                    <h2 id="shift-heading">Shift start &amp; end</h2>
                </div>
            </div>

            <form method="post" action="<?= e(url('admin/shift')) ?>" class="form form--compact">
                <?= Sanitizer::csrfField() ?>
                <input type="hidden" name="shift_date" value="<?= e($today) ?>">
                <div class="admin-form-row">
                    <div class="form-field">
                        <label for="shift-start">Shift started</label>
                        <input
                            class="input"
                            id="shift-start"
                            name="started_at"
                            type="datetime-local"
                            value="<?= e($asInputValue($shift['started_at'] ?? null)) ?>"
                        >
                    </div>
                    <div class="form-field">
                        <label for="shift-end">Shift ended</label>
                        <input
                            class="input"
                            id="shift-end"
                            name="ended_at"
                            type="datetime-local"
                            value="<?= e($asInputValue($shift['ended_at'] ?? null)) ?>"
                        >
                    </div>
                </div>
                <button class="btn btn--primary btn--block" type="submit">Save shift times</button>
            </form>

            <?php if (!empty($shift['started_at']) || !empty($shift['ended_at'])): ?>
                <p class="form-hint">
                    Recorded: <?= e($formatWhen($shift['started_at'] ?? null)) ?>
                    &ndash; <?= e($formatWhen($shift['ended_at'] ?? null)) ?>
                </p>
            <?php endif; ?>
        </section>

        <section class="panel" aria-labelledby="qr-heading">
            <div class="panel__head">
                <div>
                    <p class="panel__eyebrow">Cashless payment</p>
                    <h2 id="qr-heading">Payment QR</h2>
                </div>
            </div>

            <?php if ($qrUrl !== null): ?>
                <div class="admin-qr-preview">
                    <img src="<?= e($qrUrl) ?>" alt="Current cashless payment QR code">
                </div>
            <?php else: ?>
                <p class="muted">No QR uploaded yet. Customers choosing cashless will see it at checkout.</p>
            <?php endif; ?>

            <form method="post" action="<?= e(url('admin/qr')) ?>" enctype="multipart/form-data" class="form form--compact">
                <?= Sanitizer::csrfField() ?>
                <div class="form-field">
                    <label for="qr-image">Upload QR image</label>
                    <input class="input input--file" id="qr-image" name="qr_image" type="file" accept="image/jpeg,image/png,image/webp,image/gif" required>
                    <p class="form-hint">JPG, PNG, WebP or GIF, up to 2 MB.</p>
                </div>
                <button class="btn btn--primary btn--block" type="submit">Upload QR</button>
            </form>

            <?php if ($qrUrl !== null): ?>
                <form
                    method="post"
                    action="<?= e(url('admin/qr/remove')) ?>"
                    class="admin-qr-remove"
                    onsubmit="return confirm('Remove the cashless payment QR? Customers will no longer see it at checkout.');"
                >
                    <?= Sanitizer::csrfField() ?>
                    <button class="btn btn--ghost btn--sm btn--block" type="submit">Remove QR</button>
                </form>
            <?php endif; ?>
        </section>
    </div>

    <section class="panel" aria-labelledby="recent-orders-heading">
        <div class="panel__head">
            <div>
                <p class="panel__eyebrow">Service</p>
                <h2 id="recent-orders-heading">Today&rsquo;s recent orders</h2>
            </div>
            <a class="btn btn--ghost btn--sm" href="<?= e(url('staff/queue')) ?>">Open kitchen queue</a>
        </div>

        <?php if ($recentOrders === []): ?>
            <div class="admin-empty">
                <p>No orders have been placed today yet.</p>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="receipt-table history-table">
                    <thead>
                        <tr>
                            <th scope="col">Order ID</th>
                            <th scope="col">Customer</th>
                            <th scope="col">Collected</th>
                            <th scope="col">Items</th>
                            <th scope="col">Total</th>
                            <th scope="col">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recentOrders as $order): ?>
                            <tr>
                                <td>
                                    <strong class="history-table__number"><?= e((string) ($order['order_number'] ?? '—')) ?></strong>
                                    <?php if (($order['status'] ?? '') === Order::STATUS_COMPLETED): ?>
                                        <a class="btn btn--ghost btn--sm" href="<?= e(url('staff/orders/' . $order['id'] . '/invoice')) ?>">
                                            Invoice
                                        </a>
                                    <?php endif; ?>
                                </td>
                                <td><?= e((string) ($order['customer_name'] ?? $order['full_name'] ?? '—')) ?></td>
                                <td><?= empty($order['pickup_time']) ? '—' : e($formatWhen($order['pickup_time'])) ?></td>
                                <td><?= e((string) ($order['item_count'] ?? 0)) ?> items</td>
                                <td><strong><?= e(money($order['total_amount'] ?? 0)) ?></strong></td>
                                <td>
                                    <span class="badge badge--<?= e((string) ($order['status_tone'] ?? 'neutral')) ?>">
                                        <?= e((string) ($order['status_label'] ?? ucfirst((string) ($order['status'] ?? 'pending')))) ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</div>

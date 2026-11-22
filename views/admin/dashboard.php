<?php
/**
 * Admin daily dashboard.
 *
 * Presentation-only: the values below are supplied by the admin controller when
 * the dashboard route is enabled. Defaults keep the view safe to render on its
 * own during development.
 *
 * @var array<string, mixed>       $stats
 * @var list<array<string, mixed>> $recentOrders
 * @var string                     $today
 */

use App\Models\User;

$stats = $stats ?? [];
$recentOrders = $recentOrders ?? ($orders ?? []);
$today = $today ?? date('Y-m-d');

$todayOrders = (int) ($stats['today_orders'] ?? $stats['orders_today'] ?? $stats['total_orders'] ?? 0);
$todayRevenue = (float) ($stats['today_revenue'] ?? $stats['revenue_today'] ?? $stats['total_revenue'] ?? 0);
$activeOrders = (int) ($stats['active_orders'] ?? $stats['active'] ?? 0);

$formatWhen = static function (mixed $value, string $format = 'g:i A'): string {
    if (!is_string($value) || trim($value) === '') {
        return '—';
    }

    $timestamp = strtotime($value);

    return $timestamp === false ? '—' : date($format, $timestamp);
};
?>
<div class="container admin-shell">
    <header class="page-head admin-head">
        <div>
            <p class="eyebrow"><span class="eyebrow__dot" aria-hidden="true"></span> Admin &middot; today</p>
            <h1>Dashboard</h1>
            <p class="page-head__lede">
                A quick read on <?= e(date('l, j F Y', strtotime($today))) ?>: orders placed,
                revenue taken and how much work is still in the kitchen.
            </p>
        </div>

        <nav class="admin-tabs" aria-label="Admin sections">
            <a class="admin-tab is-active" href="<?= e(url('admin')) ?>" aria-current="page">Dashboard</a>
            <a class="admin-tab" href="<?= e(url('admin/menu')) ?>">Menu Items</a>
            <a class="admin-tab" href="<?= e(url('admin/inventory')) ?>">Daily Inventory</a>
        </nav>
    </header>

    <div class="kpi-grid">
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

        <article class="kpi-card kpi-card--warning">
            <span class="kpi-card__icon" aria-hidden="true">&#9203;</span>
            <p class="kpi-card__label">Active / Pending Orders</p>
            <p class="kpi-card__value"><?= e((string) $activeOrders) ?></p>
            <p class="kpi-card__hint">Still with the kitchen</p>
        </article>
    </div>

    <section class="panel" aria-labelledby="recent-orders-heading">
        <div class="panel__head">
            <div>
                <p class="panel__eyebrow">Live service</p>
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
                            <th scope="col">Pickup</th>
                            <th scope="col">Items</th>
                            <th scope="col">Total</th>
                            <th scope="col">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recentOrders as $order): ?>
                            <tr>
                                <td><strong class="history-table__number"><?= e((string) ($order['order_number'] ?? '—')) ?></strong></td>
                                <td>
                                    <?= e((string) ($order['customer_name'] ?? $order['full_name'] ?? '—')) ?>
                                    <?php if (!empty($order['customer_role'])): ?>
                                        <span class="muted"><?= e(User::roleLabel((string) $order['customer_role'])) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td><?= e($formatWhen($order['pickup_time'] ?? null)) ?></td>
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

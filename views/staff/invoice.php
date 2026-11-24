<?php
/**
 * Printable staff invoice for a completed order.
 *
 * @var array<string, mixed> $order
 */

$formatWhen = static function (mixed $value): string {
    if (!is_string($value) || trim($value) === '') {
        return '—';
    }

    $timestamp = strtotime($value);

    return $timestamp === false ? '—' : date('j M Y, g:i A', $timestamp);
};

$items = is_array($order['items'] ?? null) ? $order['items'] : [];
?>
<div class="container invoice-shell">
    <div class="invoice-actions no-print">
        <a class="btn btn--ghost" href="<?= e(url('staff/queue')) ?>">&larr; Back to kitchen queue</a>
        <button type="button" class="btn btn--primary" onclick="window.print()">Print invoice</button>
    </div>

    <article class="invoice-paper" aria-labelledby="invoice-heading">
        <header class="invoice-paper__head">
            <div class="invoice-brand">
                <span class="brand__mark" aria-hidden="true">SL</span>
                <div>
                    <strong><?= e((string) config('app.name', 'SkipLyne')) ?></strong>
                    <span>School Canteen Pre-Ordering</span>
                </div>
            </div>
            <div>
                <h1 id="invoice-heading">Invoice</h1>
                <p><strong><?= e((string) $order['order_number']) ?></strong></p>
            </div>
        </header>

        <dl class="invoice-meta">
            <div>
                <dt>Customer</dt>
                <dd><?= e((string) ($order['customer_name'] ?? 'Customer')) ?></dd>
            </div>
            <div>
                <dt>Mode of payment</dt>
                <dd><?= e(($order['payment_method'] ?? 'cash') === 'cashless' ? 'Cashless (QR)' : 'Cash at the counter') ?></dd>
            </div>
            <div>
                <dt>Order placed</dt>
                <dd><?= e($formatWhen($order['placed_at'] ?? null)) ?></dd>
            </div>
            <div>
                <dt>Pickup time (actual)</dt>
                <dd><?= e($formatWhen($order['pickup_time'] ?? null)) ?></dd>
            </div>
        </dl>

        <table class="receipt-table invoice-table">
            <thead>
                <tr>
                    <th scope="col">Item</th>
                    <th scope="col">Qty</th>
                    <th scope="col">Unit price</th>
                    <th scope="col">Line total</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $line): ?>
                    <tr>
                        <td><?= e((string) $line['item_name']) ?></td>
                        <td><?= e((string) $line['quantity']) ?></td>
                        <td><?= e(money($line['price_at_purchase'])) ?></td>
                        <td><?= e(money($line['line_total'])) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr>
                    <th scope="row" colspan="3">Subtotal</th>
                    <td><?= e(money($order['subtotal'])) ?></td>
                </tr>
                <tr class="receipt-table__grand">
                    <th scope="row" colspan="3">Total paid</th>
                    <td><?= e(money($order['total_amount'])) ?></td>
                </tr>
            </tfoot>
        </table>

        <?php if (!empty($order['notes'])): ?>
            <p class="invoice-notes"><strong>Kitchen notes:</strong> <?= nl2br(e((string) $order['notes'])) ?></p>
        <?php endif; ?>

        <footer class="invoice-paper__foot">
            <p>Thank you for ordering with <?= e((string) config('app.name', 'SkipLyne')) ?>.</p>
        </footer>
    </article>
</div>

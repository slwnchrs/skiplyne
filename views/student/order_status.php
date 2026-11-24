<?php
/**
 * Order receipt and kitchen status.
 *
 * @var array<string, mixed> $order
 * @var bool                 $isNew
 * @var string               $accountName
 */

use App\Helpers\Sanitizer;
use App\Models\Order;

$formatWhen = static function (mixed $value, string $format = 'l j M Y, g:i A'): string {
    if (!is_string($value) || trim($value) === '') {
        return '—';
    }

    $timestamp = strtotime($value);

    return $timestamp === false ? '—' : date($format, $timestamp);
};

$timeline = [
    Order::STATUS_PENDING => ['Pending', 'The kitchen has your order.'],
    Order::STATUS_PREPARING => ['Preparing', 'Your food is being cooked.'],
    Order::STATUS_READY => ['Ready for Pickup', 'Collect it at the counter.'],
    Order::STATUS_COMPLETED => ['Completed', 'Enjoy your lunch.'],
];

$status = (string) $order['status'];
$stepKeys = array_keys($timeline);
$currentIndex = array_search($status, $stepKeys, true);
$isCancelled = $status === Order::STATUS_CANCELLED;
$items = is_array($order['items'] ?? null) ? $order['items'] : [];
?>
<div
    class="container"
    data-order-status
    data-order-id="<?= e((string) $order['id']) ?>"
    data-status-url="<?= e(url('orders/' . $order['id'] . '/status')) ?>"
    data-status="<?= e($status) ?>"
    data-poll-ms="5000"
>
    <?php if ($isNew): ?>
        <section class="order-confirmation" data-cart-clear aria-labelledby="confirmation-heading">
            <span class="order-confirmation__icon" aria-hidden="true">&#10003;</span>
            <div>
                <p class="eyebrow">Order confirmed</p>
                <h2 id="confirmation-heading">Thank you &mdash; we have your order.</h2>
                <p>
                    Your order number is <strong><?= e((string) $order['order_number']) ?></strong>.
                    Keep this page handy; the kitchen will move it through the queue.
                </p>
            </div>
        </section>
    <?php endif; ?>

    <header class="page-head order-head">
        <div>
            <a class="btn btn--ghost btn--sm order-back" href="<?= e(url('orders')) ?>">
                <span aria-hidden="true">&larr;</span> Back to order history
            </a>
            <p class="eyebrow">
                <span class="eyebrow__dot" aria-hidden="true"></span>
                Order receipt
            </p>
            <h1>Order <?= e((string) $order['order_number']) ?></h1>
            <p class="page-head__lede">
                Placed <?= e($formatWhen($order['placed_at'] ?? null)) ?>.
                Your collection time is recorded when staff hand over the order.
            </p>
        </div>
        <div class="order-head__side">
            <span class="badge badge--<?= e((string) $order['status_tone']) ?> order-head__status" data-order-badge>
                <?= e((string) $order['status_label']) ?>
            </span>
            <a class="btn btn--ghost btn--sm" href="<?= e(url('orders')) ?>">All orders</a>
            <?php if ($status === Order::STATUS_PENDING): ?>
                <form
                    method="post"
                    action="<?= e(url('orders/' . $order['id'] . '/cancel')) ?>"
                    onsubmit="return confirm('Cancel this order? Reserved stock will be returned and the kitchen will not prepare it.');"
                >
                    <?= Sanitizer::csrfField() ?>
                    <button class="btn btn--danger btn--sm" type="submit">Cancel order</button>
                </form>
            <?php endif; ?>
        </div>
    </header>

    <div class="alert alert--error" role="alert" data-order-cancelled <?= $isCancelled ? '' : 'hidden' ?>>
        This order was cancelled, so no food will be prepared for it. Any reserved
        stock has been returned to today&rsquo;s menu. Contact the canteen counter if
        you think that is a mistake.
    </div>

    <ol class="order-progress" aria-label="Order progress" data-order-timeline <?= $isCancelled ? 'hidden' : '' ?>>
        <?php foreach ($timeline as $key => [$label, $hint]): ?>
            <?php
            $index = array_search($key, $stepKeys, true);
            $state = 'upcoming';

            if ($currentIndex !== false && $index !== false) {
                if ($index < $currentIndex) {
                    $state = 'complete';
                } elseif ($index === $currentIndex) {
                    $state = 'current';
                }
            }
            ?>
            <li class="order-progress__step order-progress__step--<?= e($state) ?>"
                data-step="<?= e($key) ?>"
                <?= $state === 'current' ? 'aria-current="step"' : '' ?>>
                <span class="order-progress__dot" aria-hidden="true"></span>
                <span class="order-progress__text">
                    <strong><?= e($label) ?></strong>
                    <small><?= e($hint) ?></small>
                </span>
            </li>
        <?php endforeach; ?>
    </ol>

    <div class="order-detail-layout">
        <section class="panel order-receipt" aria-labelledby="receipt-items-heading">
            <div class="panel__head">
                <div>
                    <p class="panel__eyebrow">What you ordered</p>
                    <h2 id="receipt-items-heading">
                        <?= e((string) $order['item_count']) ?>
                        item<?= (int) $order['item_count'] === 1 ? '' : 's' ?>
                    </h2>
                </div>
            </div>

            <div class="table-wrap">
                <table class="receipt-table">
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
            </div>
        </section>

        <aside class="panel order-facts" aria-labelledby="order-facts-heading">
            <p class="panel__eyebrow">Order details</p>
            <h2 id="order-facts-heading">Payment &amp; notes</h2>

            <dl class="order-facts__list">
                <div>
                    <dt>Receipt account</dt>
                    <dd><?= e($accountName) ?></dd>
                </div>
                <div>
                    <dt>Mode of payment</dt>
                    <dd><?= e(($order['payment_method'] ?? 'cash') === 'cashless' ? 'Cashless (QR)' : 'Cash at the counter') ?></dd>
                </div>
                <?php if (!empty($order['pickup_time'])): ?>
                    <div>
                        <dt>Collected</dt>
                        <dd><?= e($formatWhen($order['pickup_time'])) ?></dd>
                    </div>
                <?php endif; ?>
                <div>
                    <dt>Placed</dt>
                    <dd><?= e($formatWhen($order['placed_at'] ?? null)) ?></dd>
                </div>
                <div>
                    <dt>Order number</dt>
                    <dd><code><?= e((string) $order['order_number']) ?></code></dd>
                </div>
                <div>
                    <dt>Kitchen notes</dt>
                    <dd>
                        <?php if (!empty($order['notes'])): ?>
                            <?= nl2br(e((string) $order['notes'])) ?>
                        <?php else: ?>
                            <span class="muted">No notes added.</span>
                        <?php endif; ?>
                    </dd>
                </div>
            </dl>

            <div class="order-facts__actions">
                <a class="btn btn--primary btn--block" href="<?= e(url('orders')) ?>">Back to order history</a>
                <a class="btn btn--ghost btn--block" href="<?= e(url('menu')) ?>">Order something else</a>
            </div>
        </aside>
    </div>

    <p class="sr-only" data-order-announcer aria-live="polite"></p>
</div>

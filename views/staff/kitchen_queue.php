<?php
/**
 * Canteen staff kitchen queue.
 *
 * Touch-first board: each active order is one card, ordered by pickup time.
 * kitchen.js refreshes the board every few seconds and posts status changes
 * through the StaffController JSON endpoint.
 *
 * @var list<array<string, mixed>>                $orders
 * @var array{pending: int, preparing: int, ready: int, active: int} $summary
 * @var string                                    $lastUpdated
 * @var int                                       $refreshMs
 */

use App\Models\Order;

$refreshMs = isset($refreshMs) ? max(5000, (int) $refreshMs) : 10000;
?>
<div
    class="container kitchen-shell"
    data-kitchen-queue
    data-queue-url="<?= e(url('staff/queue/data')) ?>"
    data-refresh-ms="<?= e((string) $refreshMs) ?>"
>
    <header class="kitchen-hero">
        <div class="kitchen-hero__copy">
            <p class="eyebrow">
                <span class="eyebrow__dot" aria-hidden="true"></span>
                Live service board
            </p>
            <h1>Kitchen queue</h1>
            <p class="kitchen-hero__lede">
                Orders are sorted by pickup time. Tap the next action as each order
                moves from the pass to the counter.
            </p>
        </div>

        <div class="kitchen-hero__actions">
            <p class="kitchen-live" data-queue-live>
                <span class="kitchen-live__dot" aria-hidden="true"></span>
                <span data-queue-live-text>Live updates on</span>
                <small data-queue-updated>Checked <?= e($lastUpdated) ?></small>
            </p>
            <button type="button" class="btn btn--ghost kitchen-refresh" data-queue-refresh>
                Refresh now
            </button>
        </div>
    </header>

    <dl class="kitchen-stats" aria-label="Queue summary">
        <div class="kitchen-stat kitchen-stat--pending">
            <dt>Pending</dt>
            <dd data-queue-count="pending"><?= e((string) $summary['pending']) ?></dd>
        </div>
        <div class="kitchen-stat kitchen-stat--preparing">
            <dt>Preparing</dt>
            <dd data-queue-count="preparing"><?= e((string) $summary['preparing']) ?></dd>
        </div>
        <div class="kitchen-stat kitchen-stat--ready">
            <dt>Ready for pickup</dt>
            <dd data-queue-count="ready"><?= e((string) $summary['ready']) ?></dd>
        </div>
        <div class="kitchen-stat kitchen-stat--active">
            <dt>Active orders</dt>
            <dd data-queue-count="active"><?= e((string) $summary['active']) ?></dd>
        </div>
    </dl>

    <div class="kitchen-toolbar">
        <div class="kitchen-filters" role="group" aria-label="Filter orders by status">
            <button type="button" class="kitchen-filter is-active" data-queue-filter="all" aria-pressed="true">
                All <span data-filter-count="all"><?= e((string) $summary['active']) ?></span>
            </button>
            <button type="button" class="kitchen-filter" data-queue-filter="<?= e(Order::STATUS_PENDING) ?>" aria-pressed="false">
                Pending <span data-filter-count="<?= e(Order::STATUS_PENDING) ?>"><?= e((string) $summary['pending']) ?></span>
            </button>
            <button type="button" class="kitchen-filter" data-queue-filter="<?= e(Order::STATUS_PREPARING) ?>" aria-pressed="false">
                Preparing <span data-filter-count="<?= e(Order::STATUS_PREPARING) ?>"><?= e((string) $summary['preparing']) ?></span>
            </button>
            <button type="button" class="kitchen-filter" data-queue-filter="<?= e(Order::STATUS_READY) ?>" aria-pressed="false">
                Ready <span data-filter-count="<?= e(Order::STATUS_READY) ?>"><?= e((string) $summary['ready']) ?></span>
            </button>
        </div>

        <p class="kitchen-toolbar__hint">
            Auto-refreshes every <?= e((string) max(5, (int) round($refreshMs / 1000))) ?> seconds.
        </p>
    </div>

    <div class="alert alert--error kitchen-alert" data-queue-alert role="alert" hidden></div>

    <section
        class="kitchen-board"
        data-queue-board
        aria-live="polite"
        aria-busy="false"
        aria-label="Active kitchen orders"
    >
        <?php require __DIR__ . '/_queue_cards.php'; ?>
    </section>

    <p class="kitchen-filter-empty" data-queue-filter-empty hidden>
        No orders match this filter right now.
    </p>

    <p class="sr-only" data-queue-announcer aria-live="polite"></p>
</div>

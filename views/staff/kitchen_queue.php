<?php
/**
 * Canteen staff kitchen queue.
 *
 * Touch-first board: each active order is one ticket, grouped into the three
 * service columns. kitchen.js refreshes the board every few seconds and posts
 * status changes through the StaffController JSON endpoint.
 *
 * @var list<array<string, mixed>>                $orders
 * @var array{pending: int, preparing: int, ready: int, active: int} $summary
 * @var string                                    $lastUpdated
 * @var int                                       $refreshMs
 */

use App\Helpers\Sanitizer;
use App\Models\Order;

$refreshMs = isset($refreshMs) ? max(5000, (int) $refreshMs) : 10000;
?>
<div
    class="container kitchen-shell"
    data-kitchen-queue
    data-queue-url="<?= e(url('staff/queue/data')) ?>"
    data-refresh-ms="<?= e((string) $refreshMs) ?>"
>
    <header class="kitchen-topbar">
        <a class="kitchen-brand" href="<?= e(url('staff/queue')) ?>">
            <span class="kitchen-brand__mark" aria-hidden="true">SL</span>
            <span class="kitchen-brand__name">SkipLyne <strong>Kitchen</strong></span>
        </a>

        <div class="kitchen-topbar__actions">
            <p class="kitchen-live" data-queue-live>
                <span class="kitchen-live__dot" aria-hidden="true"></span>
                <span data-queue-live-text>Live</span>
                <small data-queue-updated>Checked <?= e($lastUpdated) ?></small>
            </p>

            <span class="kitchen-active-count">
                Active <strong data-queue-count="active"><?= e((string) $summary['active']) ?></strong>
            </span>

            <button type="button" class="btn btn--ghost btn--sm kitchen-refresh" data-queue-refresh>
                Refresh
            </button>

            <form method="post" action="<?= e(url('logout')) ?>" class="kitchen-logout">
                <?= Sanitizer::csrfField() ?>
                <button type="submit" class="btn btn--ghost btn--sm">Log out</button>
            </form>
        </div>
    </header>

    <div class="kitchen-heading">
        <div>
            <p class="kitchen-eyebrow">Live service board</p>
            <h1>Kitchen queue</h1>
        </div>
        <p class="kitchen-heading__hint">
            Tap the next action on each ticket as it moves from the pass to the counter.
            Auto-refreshes every <?= e((string) max(5, (int) round($refreshMs / 1000))) ?> seconds.
        </p>
    </div>

    <nav class="kitchen-filters" aria-label="Filter orders">
        <button type="button" class="kitchen-filter is-active" data-queue-filter="all" aria-pressed="true">
            All <span data-filter-count="all"><?= e((string) $summary['active']) ?></span>
        </button>
        <button type="button" class="kitchen-filter" data-queue-filter="pending" aria-pressed="false">
            New <span data-filter-count="pending"><?= e((string) $summary['pending']) ?></span>
        </button>
        <button type="button" class="kitchen-filter" data-queue-filter="preparing" aria-pressed="false">
            Preparing <span data-filter-count="preparing"><?= e((string) $summary['preparing']) ?></span>
        </button>
        <button type="button" class="kitchen-filter" data-queue-filter="ready_for_pickup" aria-pressed="false">
            Ready <span data-filter-count="ready"><?= e((string) $summary['ready']) ?></span>
        </button>
    </nav>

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

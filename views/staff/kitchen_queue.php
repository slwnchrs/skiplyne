<?php
/**
 * Canteen staff kitchen queue.
 *
 * A plain grid of order cards: the old New / Preparing / Ready columns and
 * filter buttons are gone. kitchen.js refreshes the cards silently and posts
 * status changes through the StaffController JSON endpoint.
 *
 * @var list<array<string, mixed>> $orders
 * @var array{pending: int, preparing: int, ready: int, active: int} $summary
 * @var string                    $lastUpdated
 * @var int                       $refreshMs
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
    <header class="page-head kitchen-heading">
        <div>
            <p class="eyebrow"><span class="eyebrow__dot" aria-hidden="true"></span> Live service board</p>
            <h1>Kitchen queue</h1>
            <p class="page-head__lede">
                Tap the next action on each ticket as it moves from the pass to the counter.
            </p>
        </div>
    </header>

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

    <p class="sr-only" data-queue-announcer aria-live="polite"></p>
</div>

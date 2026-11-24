<?php
/**
 * Canteen staff kitchen queue.
 *
 * A plain grid of order cards: served tickets leave the board, and each card
 * can be expanded to show its full item list. Staff must clock in before any
 * ticket can be processed; the gate below is backed by a server-side check.
 *
 * @var list<array<string, mixed>> $orders
 * @var array{pending: int, preparing: int, ready: int, active: int} $summary
 * @var array<string, mixed>|null $shift
 * @var bool                    $shiftActive
 * @var string                  $lastUpdated
 * @var int                     $refreshMs
 */

use App\Helpers\Auth;
use App\Helpers\Sanitizer;
use App\Models\ServiceShift;

$shift = $shift ?? null;
$shiftActive = $shiftActive ?? ServiceShift::isActive($shift);
$refreshMs = isset($refreshMs) ? max(5000, (int) $refreshMs) : 10000;

$formatWhen = static function (mixed $value): string {
    if (!is_string($value) || trim($value) === '') {
        return '—';
    }

    $timestamp = strtotime($value);

    return $timestamp === false ? '—' : date('g:i A', $timestamp);
};
?>
<div
    class="container kitchen-shell"
    data-kitchen-queue
    data-queue-url="<?= e(url('staff/queue/data')) ?>"
    data-refresh-ms="<?= e((string) $refreshMs) ?>"
    data-shift-active="<?= $shiftActive ? '1' : '0' ?>"
>
    <header class="page-head kitchen-heading">
        <div>
            <p class="eyebrow"><span class="eyebrow__dot" aria-hidden="true"></span> Live service board</p>
            <h1>Kitchen queue</h1>
            <p class="page-head__lede">
                Tap the next action on each ticket as it moves from the pass to the counter.
                Served orders leave the board automatically.
            </p>
        </div>

        <div class="kitchen-shift">
            <?php if ($shiftActive): ?>
                <p class="kitchen-shift__status">
                    <span class="kitchen-shift__dot" aria-hidden="true"></span>
                    Shift started <?= e($formatWhen($shift['started_at'] ?? null)) ?>
                </p>
                <form
                    method="post"
                    action="<?= e(url('staff/shift/end')) ?>"
                    onsubmit="return confirm('End your shift? Kitchen order processing will stop until you start again.');"
                >
                    <?= Sanitizer::csrfField() ?>
                    <button class="btn btn--ghost btn--sm" type="submit">End shift</button>
                </form>
            <?php else: ?>
                <p class="kitchen-shift__status kitchen-shift__status--off">
                    <span class="kitchen-shift__dot" aria-hidden="true"></span>
                    No active shift
                </p>
                <form method="post" action="<?= e(url('staff/shift/start')) ?>">
                    <?= Sanitizer::csrfField() ?>
                    <button class="btn btn--primary btn--sm" type="submit">Start shift</button>
                </form>
            <?php endif; ?>
        </div>
    </header>

    <div class="kitchen-toolbar">
        <p class="kitchen-toolbar__hint">
            <?= e((string) count($orders)) ?> active order<?= count($orders) === 1 ? '' : 's' ?>
            &middot; details hidden by default
        </p>
        <button
            type="button"
            class="btn btn--ghost btn--sm"
            data-queue-details-toggle
            aria-pressed="false"
        >Show full orders</button>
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

    <p class="sr-only" data-queue-announcer aria-live="polite"></p>
</div>

<?php if (!$shiftActive): ?>
    <div class="kitchen-shift-gate" data-shift-gate role="dialog" aria-modal="true" aria-labelledby="shift-gate-heading">
        <div class="kitchen-shift-gate__card">
            <span class="kitchen-shift-gate__icon" aria-hidden="true">&#9200;</span>
            <p class="panel__eyebrow">Before you begin</p>
            <h2 id="shift-gate-heading">Start your shift</h2>
            <p>
                Clock in before processing kitchen orders. Your start time is recorded for
                today's service and the queue unlocks as soon as you begin.
            </p>
            <form method="post" action="<?= e(url('staff/shift/start')) ?>">
                <?= Sanitizer::csrfField() ?>
                <button class="btn btn--primary btn--block" type="submit">Start my shift</button>
            </form>
            <a class="kitchen-shift-gate__back" href="<?= e(url(Auth::isAdmin() ? 'admin' : 'account')) ?>">
                Not ready? Go back
            </a>
        </div>
    </div>
<?php endif; ?>

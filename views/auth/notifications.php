<?php
/**
 * Signed-in user's notification inbox.
 *
 * Updates remain here until the signed-in account marks them read.
 *
 * @var list<array<string, mixed>> $notifications
 */

use App\Helpers\Auth;
use App\Helpers\Sanitizer;

$formatWhen = static function (mixed $value): string {
    if (!is_string($value) || trim($value) === '') {
        return '—';
    }

    $timestamp = strtotime($value);

    return $timestamp === false ? '—' : date('j M Y, g:i A', $timestamp);
};

$typeMeta = [
    'order' => ['label' => 'Order update', 'badge' => 'badge--info', 'icon' => '&#128236;'],
    'staff' => ['label' => 'Kitchen', 'badge' => 'badge--warning', 'icon' => '&#127859;'],
    'update' => ['label' => 'Update', 'badge' => 'badge--neutral', 'icon' => '&#128276;'],
];
?>
<div class="container notifications-shell">
    <header class="page-head">
        <div>
            <p class="eyebrow"><span class="eyebrow__dot" aria-hidden="true"></span> Your inbox</p>
            <h1>Notifications</h1>
            <p class="page-head__lede">
                Every update for this account remains visible until you mark it read.
            </p>
        </div>
    </header>

    <section class="panel notifications-panel" aria-labelledby="notifications-heading">
        <div class="panel__head">
            <div>
                <p class="panel__eyebrow">Latest activity</p>
                <h2 id="notifications-heading">All updates</h2>
            </div>
            <div class="panel__head-actions">
                <?php if ($notifications !== []): ?>
                    <form method="post" action="<?= e(url('notifications/read')) ?>">
                        <?= Sanitizer::csrfField() ?>
                        <button type="submit" class="btn btn--ghost btn--sm">Mark all read</button>
                    </form>
                <?php endif; ?>
                <span class="badge badge--neutral">
                    <?= e((string) count($notifications)) ?> update<?= count($notifications) === 1 ? '' : 's' ?>
                </span>
            </div>
        </div>

        <?php if ($notifications === []): ?>
            <div class="admin-empty">
                <p>You&rsquo;re all caught up. New order and kitchen updates will show up here.</p>
                <a class="btn btn--primary btn--sm" href="<?= e(url(Auth::homePath(Auth::role()))) ?>">Back to your dashboard</a>
            </div>
        <?php else: ?>
            <ul class="notification-list">
                <?php foreach ($notifications as $notification): ?>
                    <?php
                    $type = (string) ($notification['type'] ?? 'update');
                    $meta = $typeMeta[$type] ?? $typeMeta['update'];
                    ?>
                    <li class="notification-item notification-item--<?= e($type) ?><?= !empty($notification['is_read']) ? ' is-read' : '' ?>">
                        <span class="notification-item__icon" aria-hidden="true"><?= $meta['icon'] ?></span>
                        <div class="notification-item__body">
                            <p class="notification-item__title"><?= e((string) $notification['title']) ?></p>
                            <?php if ((string) ($notification['message'] ?? '') !== ''): ?>
                                <p class="notification-item__message"><?= e((string) $notification['message']) ?></p>
                            <?php endif; ?>
                            <p class="notification-item__time"><?= e($formatWhen($notification['created_at'] ?? null)) ?></p>
                        </div>
                        <span class="badge <?= e($meta['badge']) ?>"><?= e($meta['label']) ?></span>
                        <?php if (empty($notification['is_read'])): ?>
                            <form method="post" action="<?= e(url('notifications/' . $notification['id'] . '/read')) ?>">
                                <?= Sanitizer::csrfField() ?>
                                <button type="submit" class="btn btn--ghost btn--sm">Mark read</button>
                            </form>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
</div>

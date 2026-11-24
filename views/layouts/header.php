<?php
/**
 * Shared page header / opening layout.
 *
 * Expected (optional) variables:
 * @var string       $title
 * @var string       $pageClass
 * @var list<string> $pageStyles Extra stylesheet filenames inside assets/css
 */

use App\Helpers\Auth;
use App\Helpers\Flash;
use App\Helpers\Sanitizer;
use App\Models\Notification;
use App\Models\User;

$title = $title ?? (string) config('app.name', 'SkipLyne');
$pageClass = $pageClass ?? '';
$pageStyles = $pageStyles ?? [];
$currentUser = Auth::user();
$notificationCount = 0;
$notifications = [];

if ($currentUser !== null) {
    try {
        $notificationModel = new Notification();
        $notificationCount = $notificationModel->countForUser((int) $currentUser['id']);
        $notifications = $notificationModel->forUser((int) $currentUser['id'], 100);
    } catch (Throwable) {
        // A missing inbox table must never break page rendering.
        $notificationCount = 0;
    }
}

$flashes = array_values(Flash::drain());
$isCustomer = Auth::canOrder();
$isAdminDashboard = $pageClass === 'page-admin' && $title === 'Dashboard';
$isAdminMenu = $pageClass === 'page-admin' && $title === 'Menu management';
$isKitchenQueue = $pageClass === 'page-kitchen';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#EA580C">
    <meta name="csrf-token" content="<?= e(Sanitizer::csrfToken()) ?>">
    <link rel="icon" href="<?= e(asset('favicon.svg')) ?>" type="image/svg+xml">
    <title><?= e($title) ?> &middot; <?= e((string) config('app.name', 'SkipLyne')) ?></title>
    <link rel="stylesheet" href="<?= e(asset('css/main.css')) ?>">
    <?php foreach ($pageStyles as $style): ?>
        <link rel="stylesheet" href="<?= e(asset('css/' . $style)) ?>">
    <?php endforeach; ?>
    <link rel="stylesheet" href="<?= e(asset('css/updates.css')) ?>">
</head>
<body class="<?= e($pageClass) ?>">
<a class="skip-link" href="#main">Skip to content</a>

<header class="site-header">
    <div class="container site-header__inner">
        <a class="brand" href="<?= e(url($currentUser !== null ? Auth::homePath((string) $currentUser['role']) : '/')) ?>"
           aria-label="<?= e((string) config('app.name', 'SkipLyne')) ?> home">
            <span class="brand__mark" aria-hidden="true">SL</span>
            <span class="brand__name"><?= e((string) config('app.name', 'SkipLyne')) ?></span>
        </a>

        <nav class="site-nav" aria-label="Main navigation">
            <?php if ($currentUser !== null): ?>
                <?php if ($isCustomer): ?>
                    <a class="site-nav__link<?= $pageClass === 'page-menu' ? ' is-active' : '' ?>" href="<?= e(url('menu')) ?>">Menu</a>
                    <a class="site-nav__link site-nav__cart<?= $pageClass === 'page-cart' ? ' is-active' : '' ?>" href="<?= e(url('cart')) ?>">
                        Cart
                        <span class="cart-count" data-cart-count hidden>0</span>
                    </a>
                    <a class="site-nav__link<?= $pageClass === 'page-orders' ? ' is-active' : '' ?>" href="<?= e(url('orders')) ?>">Order history</a>
                <?php elseif (Auth::isStaff() && !Auth::isAdmin()): ?>
                    <a class="site-nav__link<?= $isKitchenQueue ? ' is-active' : '' ?>" href="<?= e(url('staff/queue')) ?>">Kitchen queue</a>
                <?php endif; ?>

                <?php if (Auth::isAdmin()): ?>
                    <a class="site-nav__link<?= $isAdminDashboard ? ' is-active' : '' ?>" href="<?= e(url('admin')) ?>">Dashboard</a>
                    <a class="site-nav__link<?= $isAdminMenu ? ' is-active' : '' ?>" href="<?= e(url('admin/menu')) ?>">Menu items</a>
                    <a class="site-nav__link<?= $isKitchenQueue ? ' is-active' : '' ?>" href="<?= e(url('staff/queue')) ?>">Kitchen queue</a>
                <?php endif; ?>

                <?php if (!Auth::isAdmin() && !$isCustomer): ?>
                    <a class="site-nav__link" href="<?= e(url('account')) ?>">Account</a>
                <?php endif; ?>

                <details class="notification-dropdown">
                    <summary
                        class="site-nav__link site-nav__notifications"
                        aria-label="Notifications<?= $notificationCount > 0 ? ' (' . $notificationCount . ' unread)' : '' ?>"
                    >
                        <span aria-hidden="true">&#128276;</span>
                        <span class="notification-badge" <?= $notificationCount > 0 ? '' : 'hidden' ?>>
                            <?= e((string) min($notificationCount, 99)) ?><?= $notificationCount > 99 ? '+' : '' ?>
                        </span>
                    </summary>
                    <div class="notification-dropdown__panel">
                        <div class="notification-dropdown__head">
                            <strong>Notifications</strong>
                            <?php if ($notifications !== []): ?>
                                <form method="post" action="<?= e(url('notifications/read')) ?>">
                                    <?= Sanitizer::csrfField() ?>
                                    <button type="submit" class="btn btn--ghost btn--sm" <?= $notificationCount === 0 ? 'disabled' : '' ?>>Mark all read</button>
                                </form>
                            <?php endif; ?>
                        </div>
                        <?php if ($notifications === []): ?>
                            <p class="notification-dropdown__empty">You&rsquo;re all caught up.</p>
                        <?php else: ?>
                            <div class="notification-dropdown__list">
                                <?php foreach ($notifications as $notification): ?>
                                    <article class="notification-dropdown__item<?= !empty($notification['is_read']) ? ' is-read' : '' ?>">
                                        <div>
                                            <strong><?= e((string) $notification['title']) ?></strong>
                                            <?php if ((string) ($notification['message'] ?? '') !== ''): ?>
                                                <p><?= e((string) $notification['message']) ?></p>
                                            <?php endif; ?>
                                        </div>
                                        <?php if (empty($notification['is_read'])): ?>
                                            <form method="post" action="<?= e(url('notifications/' . $notification['id'] . '/read')) ?>">
                                                <?= Sanitizer::csrfField() ?>
                                                <button type="submit" class="notification-read-button">Mark read</button>
                                            </form>
                                        <?php else: ?>
                                            <span class="notification-read-label">Read</span>
                                        <?php endif; ?>
                                    </article>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                        <a class="notification-dropdown__view-all" href="<?= e(url('notifications')) ?>">View notification history</a>
                    </div>
                </details>

                <form method="post" action="<?= e(url('logout')) ?>" class="site-nav__logout">
                    <?= Sanitizer::csrfField() ?>
                    <button type="submit" class="btn btn--ghost btn--sm">Log out</button>
                </form>
            <?php else: ?>
                <a class="btn btn--ghost btn--sm" href="<?= e(url('login')) ?>">Sign in</a>
                <a class="btn btn--primary btn--sm" href="<?= e(url('register')) ?>">Create account</a>
            <?php endif; ?>
        </nav>
    </div>
</header>

<main id="main" class="site-main">
    <?php if ($flashes !== []): ?>
        <div class="container">
            <div class="flash-stack" data-flash-toast>
                <?php foreach ($flashes as $flash): ?>
                    <?php
                    $flashType = in_array($flash['type'] ?? '', ['success', 'error', 'warning', 'info'], true)
                        ? $flash['type']
                        : 'info';
                    ?>
                    <div class="alert alert--<?= e($flashType) ?> flash-toast"
                         role="<?= $flashType === 'error' ? 'alert' : 'status' ?>">
                        <span><?= e((string) ($flash['message'] ?? '')) ?></span>
                         <button type="button" class="flash-toast__close" data-flash-dismiss aria-label="Dismiss notification">&times;</button>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>

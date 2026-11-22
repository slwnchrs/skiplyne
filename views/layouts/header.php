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
use App\Models\User;

$title = $title ?? (string) config('app.name', 'SkipLyne');
$pageClass = $pageClass ?? '';
$pageStyles = $pageStyles ?? [];
$currentUser = Auth::user();
$flashes = array_values(Flash::drain());
$isCustomer = Auth::canOrder();
$isAdminDashboard = $pageClass === 'page-admin' && $title === 'Dashboard';
$isAdminMenu = $pageClass === 'page-admin' && $title === 'Menu management';
$isAdminInventory = $pageClass === 'page-admin' && $title === 'Daily inventory';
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
                    <a class="site-nav__link" href="<?= e(url('orders') . '#active-order') ?>">Active order</a>
                    <a class="site-nav__link<?= $pageClass === 'page-orders' ? ' is-active' : '' ?>" href="<?= e(url('orders')) ?>">Order history</a>
                <?php elseif (Auth::isStaff()): ?>
                    <a class="site-nav__link<?= $pageClass === 'page-kitchen' ? ' is-active' : '' ?>" href="<?= e(url('staff/queue')) ?>">Kitchen queue</a>
                <?php endif; ?>

                <?php if (Auth::isAdmin()): ?>
                    <a class="site-nav__link<?= $isAdminDashboard ? ' is-active' : '' ?>" href="<?= e(url('admin')) ?>">Dashboard</a>
                    <a class="site-nav__link<?= $isAdminMenu ? ' is-active' : '' ?>" href="<?= e(url('admin/menu')) ?>">Menu items</a>
                    <a class="site-nav__link<?= $isAdminInventory ? ' is-active' : '' ?>" href="<?= e(url('admin/inventory')) ?>">Daily inventory</a>
                <?php endif; ?>

                <?php if (!Auth::isAdmin() && !$isCustomer): ?>
                    <a class="site-nav__link" href="<?= e(url('account')) ?>">Account</a>
                <?php endif; ?>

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

<?php if ($isCustomer && in_array($pageClass, ['page-menu', 'page-cart', 'page-orders', 'page-order-status'], true)): ?>
    <aside class="customer-sidebar" aria-label="Customer navigation">
        <a class="customer-sidebar__brand" href="<?= e(url('menu')) ?>" aria-label="SkipLyne menu">
            <span class="brand__mark" aria-hidden="true">SL</span>
        </a>
        <nav class="customer-sidebar__nav" aria-label="Customer navigation">
            <a class="customer-sidebar__link<?= in_array($pageClass, ['page-menu', 'page-cart'], true) ? ' is-active' : '' ?>"
               href="<?= e(url('menu')) ?>"
               <?= in_array($pageClass, ['page-menu', 'page-cart'], true) ? 'aria-current="page"' : '' ?>>
                <span class="customer-sidebar__icon"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1h-5v-7H9v7H4a1 1 0 0 1-1-1z"/></svg></span>
                <span>Menu</span>
            </a>
            <a class="customer-sidebar__link<?= $pageClass === 'page-orders' ? ' is-active' : '' ?>"
               href="<?= e(url('orders')) ?>"
               <?= $pageClass === 'page-orders' ? 'aria-current="page"' : '' ?>>
                <span class="customer-sidebar__icon"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 3h10a2 2 0 0 1 2 2v16l-7-4-7 4V5a2 2 0 0 1 2-2Z"/><path d="M9 8h6M9 12h6"/></svg></span>
                <span>History</span>
            </a>
            <a class="customer-sidebar__link<?= $pageClass === 'page-order-status' ? ' is-active' : '' ?>"
               href="<?= e(url('orders') . '#active-order') ?>"
               <?= $pageClass === 'page-order-status' ? 'aria-current="page"' : '' ?>>
                <span class="customer-sidebar__icon"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg></span>
                <span>Tracking</span>
            </a>
        </nav>
        <form method="post" action="<?= e(url('logout')) ?>" class="customer-sidebar__logout">
            <?= Sanitizer::csrfField() ?>
            <button class="customer-sidebar__link" type="submit" aria-label="Log out">
                <span class="customer-sidebar__icon"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M10 17l5-5-5-5M15 12H3"/><path d="M12 3h6a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-6"/></svg></span>
                <span>Log out</span>
            </button>
        </form>
    </aside>
<?php endif; ?>

<main id="main" class="site-main">
    <?php if ($flashes !== []): ?>
        <div class="container">
            <div class="flash-stack">
                <?php foreach ($flashes as $flash): ?>
                    <?php
                    $flashType = in_array($flash['type'] ?? '', ['success', 'error', 'warning', 'info'], true)
                        ? $flash['type']
                        : 'info';
                    ?>
                    <div class="alert alert--<?= e($flashType) ?>"
                         role="<?= $flashType === 'error' ? 'alert' : 'status' ?>">
                        <?= e((string) ($flash['message'] ?? '')) ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>

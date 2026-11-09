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
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#146c43">
    <meta name="csrf-token" content="<?= e(Sanitizer::csrfToken()) ?>">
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
        <a class="brand" href="<?= e(url('/')) ?>" aria-label="<?= e((string) config('app.name', 'SkipLyne')) ?> home">
            <span class="brand__mark" aria-hidden="true">SL</span>
            <span class="brand__name"><?= e((string) config('app.name', 'SkipLyne')) ?></span>
        </a>

        <nav class="site-nav" aria-label="Account">
            <?php if ($currentUser !== null): ?>
                <?php if (Auth::canOrder()): ?>
                    <a class="site-nav__link" href="<?= e(url('menu')) ?>">Menu</a>
                    <a class="site-nav__link site-nav__cart" href="<?= e(url('cart')) ?>">
                        Cart
                        <span class="cart-count" data-cart-count hidden>0</span>
                    </a>
                    <a class="site-nav__link" href="<?= e(url('orders')) ?>">Orders</a>
                <?php endif; ?>

                <?php if (Auth::isStaff()): ?>
                    <a class="site-nav__link" href="<?= e(url('staff/queue')) ?>">Kitchen queue</a>
                <?php endif; ?>

                <?php if (Auth::isAdmin()): ?>
                    <a class="site-nav__link" href="<?= e(url('admin/menu')) ?>">Menu admin</a>
                    <a class="site-nav__link" href="<?= e(url('admin/inventory')) ?>">Inventory</a>
                <?php endif; ?>

                <a class="site-nav__link" href="<?= e(url('account')) ?>">Account</a>

                <a class="user-chip" href="<?= e(url('account')) ?>" title="<?= e((string) $currentUser['email']) ?>">
                    <span class="user-chip__avatar" aria-hidden="true">
                        <?= e(mb_strtoupper(mb_substr((string) $currentUser['full_name'], 0, 1))) ?>
                    </span>
                    <span class="user-chip__text">
                        <span class="user-chip__name"><?= e((string) $currentUser['full_name']) ?></span>
                        <span class="user-chip__role"><?= e(User::roleLabel((string) $currentUser['role'])) ?></span>
                    </span>
                </a>

                <form method="post" action="<?= e(url('logout')) ?>" class="site-nav__logout">
                    <?= Sanitizer::csrfField() ?>
                    <button type="submit" class="btn btn--ghost btn--sm">Sign out</button>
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

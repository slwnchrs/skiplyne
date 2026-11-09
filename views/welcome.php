<?php
/**
 * Landing page / infrastructure self-check.
 *
 * @var string      $phpVersion
 * @var string      $environment
 * @var bool        $debug
 * @var string      $autoloader
 * @var string      $timezone
 * @var bool        $databaseConnected
 * @var string|null $databaseError
 * @var list<array{method: string, uri: string}> $routes
 */

use App\Helpers\Auth;
use App\Models\User;

$currentUser = Auth::user();
$authRoutes = ['/login', '/register', '/account', '/logout'];

$phaseForRoute = static function (string $uri) use ($authRoutes): string {
    if (in_array($uri, $authRoutes, true)) {
        return '2 &middot; Authentication';
    }

    if ($uri === '/cart' || $uri === '/orders' || str_starts_with($uri, '/orders/')) {
        return '4 &middot; Cart &amp; orders';
    }

    if ($uri === '/menu' || str_starts_with($uri, '/admin')) {
        return '3 &middot; Menu &amp; inventory';
    }

    if ($uri === '/staff' || str_starts_with($uri, '/staff/')) {
        return '5 &middot; Kitchen queue';
    }

    return '1 &middot; Infrastructure';
};
?>
<section class="hero">
    <?php if ($currentUser !== null): ?>
        <p class="eyebrow">
            <span class="eyebrow__dot" aria-hidden="true"></span>
            Signed in &middot; <?= e(User::roleLabel((string) $currentUser['role'])) ?>
        </p>
        <h1>Welcome back, <?= e(strtok((string) $currentUser['full_name'], ' ') ?: (string) $currentUser['full_name']) ?>.</h1>
        <p class="hero__lede">
            Your SkipLyne session is active. Browse today&rsquo;s live menu, build a cart,
            reserve a pickup slot and watch the kitchen move your order to ready.
        </p>
    <?php else: ?>
        <p class="eyebrow"><span class="eyebrow__dot" aria-hidden="true"></span> Phase 5 &middot; Kitchen is live</p>
        <h1>SkipLyne is ready for the lunch rush.</h1>
        <p class="hero__lede">
            Secure accounts, a live menu with daily stock, pickup slots and a real-time
            kitchen queue are wired up. Sign in as a student to order, as staff to run
            service, or as an admin to manage the counter.
        </p>
    <?php endif; ?>

    <div class="hero__actions">
        <?php if ($currentUser !== null): ?>
            <a class="btn btn--primary" href="<?= e(url(Auth::isAdmin() ? 'admin/menu' : (Auth::canOrder() ? 'menu' : 'account'))) ?>">
                <?= Auth::isAdmin() ? 'Manage the menu' : (Auth::canOrder() ? 'Browse the menu' : 'Open your account') ?>
            </a>
            <a class="btn btn--ghost" href="<?= e(url('account')) ?>">Open your account</a>
        <?php else: ?>
            <a class="btn btn--primary" href="<?= e(url('login')) ?>">Sign in</a>
            <a class="btn btn--ghost" href="<?= e(url('register')) ?>">Create account</a>
        <?php endif; ?>
    </div>
</section>

<section id="system-status" class="panel" aria-labelledby="system-status-heading">
    <div class="panel__head">
        <div>
            <p class="panel__eyebrow">Diagnostics</p>
            <h2 id="system-status-heading">System status</h2>
        </div>
        <span class="badge badge--success">Router active</span>
    </div>

    <dl class="status-grid">
        <div class="status-grid__item">
            <dt>PHP runtime</dt>
            <dd><?= e($phpVersion) ?> <span class="status-grid__hint">8.1+ required</span></dd>
        </div>

        <div class="status-grid__item">
            <dt>Environment</dt>
            <dd>
                <span class="badge badge--neutral"><?= e($environment) ?></span>
                <?php if ($debug): ?>
                    <span class="badge badge--warning">debug on</span>
                <?php endif; ?>
            </dd>
        </div>

        <div class="status-grid__item">
            <dt>Autoloader</dt>
            <dd><?= e($autoloader) ?></dd>
        </div>

        <div class="status-grid__item">
            <dt>Timezone</dt>
            <dd><?= e($timezone) ?></dd>
        </div>

        <div class="status-grid__item">
            <dt>Session</dt>
            <dd>
                <?php if ($currentUser !== null): ?>
                    <span class="badge badge--success">Authenticated</span>
                    <span class="status-grid__hint"><?= e((string) $currentUser['email']) ?></span>
                <?php else: ?>
                    <span class="badge badge--neutral">Guest</span>
                    <span class="status-grid__hint">No active account session.</span>
                <?php endif; ?>
            </dd>
        </div>

        <div class="status-grid__item">
            <dt>Security</dt>
            <dd>
                <span class="badge badge--success">CSRF protected</span>
                <span class="status-grid__hint">Prepared statements &middot; hashed passwords</span>
            </dd>
        </div>

        <div class="status-grid__item status-grid__item--wide">
            <dt>Database</dt>
            <dd>
                <?php if ($databaseConnected): ?>
                    <span class="badge badge--success">Connected</span>
                    <span class="status-grid__hint"><?= e((string) config('database.database')) ?> is accepting queries.</span>
                <?php else: ?>
                    <span class="badge badge--danger">Not connected</span>
                    <span class="status-grid__hint">
                        Run <code>database/schema.sql</code> in MySQL, then confirm the credentials in <code>.env</code>.
                    </span>
                    <?php if ($debug && $databaseError !== null): ?>
                        <p class="status-grid__error"><?= e($databaseError) ?></p>
                    <?php endif; ?>
                <?php endif; ?>
            </dd>
        </div>
    </dl>
</section>

<section class="panel" aria-labelledby="routes-heading">
    <div class="panel__head">
        <div>
            <p class="panel__eyebrow">Router table</p>
            <h2 id="routes-heading">Registered routes</h2>
        </div>
        <span class="badge badge--neutral"><?= e((string) count($routes)) ?> route<?= count($routes) === 1 ? '' : 's' ?></span>
    </div>

    <div class="table-wrap">
        <table class="route-table">
            <thead>
                <tr>
                    <th scope="col">Method</th>
                    <th scope="col">URI</th>
                    <th scope="col">Phase</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($routes as $route): ?>
                    <?php $phase = $phaseForRoute((string) $route['uri']); ?>
                    <tr>
                        <td><span class="method method--<?= e(strtolower($route['method'])) ?>"><?= e($route['method']) ?></span></td>
                        <td><code><?= e($route['uri']) ?></code></td>
                        <td class="muted"><?= $phase ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<aside class="callout">
    <h2>Next up: Phase 5</h2>
    <p>Kitchen queue &mdash; staff move orders from pending through preparing to ready for pickup, with live status updates for customers.</p>
</aside>

<?php
/**
 * Public landing page.
 *
 * Presentation only: the front controller still supplies environment and
 * database diagnostics for smoke tests, but the homepage now focuses on the
 * canteen pre-ordering experience rather than raw developer output.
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
$isCustomer = Auth::canOrder();
$isAdmin = Auth::isAdmin();
$isStaff = Auth::isStaff();

if ($currentUser !== null) {
    $primaryHref = $isAdmin
        ? url('admin/menu')
        : ($isCustomer ? url('menu') : ($isStaff ? url('staff/queue') : url('account')));
    $primaryLabel = $isAdmin
        ? 'Manage the menu'
        : ($isCustomer ? 'Browse today’s menu' : ($isStaff ? 'Open kitchen queue' : 'Open your account'));
    $secondaryHref = $isCustomer ? url('orders') : url('account');
    $secondaryLabel = $isCustomer ? 'Your orders' : 'Your account';
} else {
    $primaryHref = url('login');
    $primaryLabel = 'Sign in';
    $secondaryHref = url('register');
    $secondaryLabel = 'Create account';
}
?>
<section class="home-hero">
    <div class="container home-hero__inner">
        <div class="home-hero__copy">
            <p class="eyebrow">
                <span class="eyebrow__dot" aria-hidden="true"></span>
                School canteen pre-ordering
            </p>
            <h1>
                Skip the lunch queue.
                <span>Eat when you’re ready.</span>
            </h1>
            <p class="home-hero__lede">
                Choose today’s meal, pick a pickup time that fits your timetable and collect
                your food at the counter — no standing in line, no sold-out surprises.
            </p>

            <div class="home-hero__actions">
                <a class="btn btn--primary btn--lg" href="<?= e($primaryHref) ?>"><?= e($primaryLabel) ?></a>
                <a class="btn btn--ghost btn--lg" href="<?= e($secondaryHref) ?>"><?= e($secondaryLabel) ?></a>
            </div>

            <ul class="home-hero__points" aria-label="SkipLyne benefits">
                <li><span aria-hidden="true">&#10003;</span> Live daily stock</li>
                <li><span aria-hidden="true">&#10003;</span> Pickup time you choose</li>
                <li><span aria-hidden="true">&#10003;</span> Kitchen status updates</li>
            </ul>

            <?php if ($currentUser !== null): ?>
                <p class="home-hero__welcome">
                    Signed in as <strong><?= e((string) $currentUser['full_name']) ?></strong>
                    <span class="badge badge--neutral"><?= e(User::roleLabel((string) $currentUser['role'])) ?></span>
                </p>
            <?php endif; ?>
        </div>

        <div class="home-hero__visual">
            <div class="home-ticket" aria-label="Example pre-order ticket">
                <div class="home-ticket__head">
                    <span class="home-ticket__brand">SkipLyne pickup</span>
                    <span class="badge badge--success">Ready</span>
                </div>

                <p class="home-ticket__number">#SL-261116</p>
                <p class="home-ticket__time">Pickup today &middot; 12:30 PM</p>

                <ul class="home-ticket__items">
                    <li><span>2&times;</span> Jollof rice &amp; chicken</li>
                    <li><span>1&times;</span> Fresh orange juice</li>
                </ul>

                <div class="home-ticket__total">
                    <span>Total</span>
                    <strong><?= e(money(1450)) ?></strong>
                </div>

                <p class="home-ticket__foot">
                    <span class="home-ticket__dot" aria-hidden="true"></span>
                    The kitchen will mark it ready when it leaves the pass.
                </p>
            </div>

            <div class="home-float-card home-float-card--stock">
                <span class="home-float-card__icon" aria-hidden="true">&#127869;</span>
                <span>
                    <strong>Live menu</strong>
                    <small>Stock updates as orders come in</small>
                </span>
            </div>

            <div class="home-float-card home-float-card--queue">
                <span class="home-float-card__icon" aria-hidden="true">&#9203;</span>
                <span>
                    <strong>Queue skipped</strong>
                    <small>Collect at your pickup time</small>
                </span>
            </div>
        </div>
    </div>
</section>

<section class="container home-section" aria-labelledby="how-heading">
    <div class="home-section__head">
        <p class="eyebrow"><span class="eyebrow__dot" aria-hidden="true"></span> How pre-ordering works</p>
        <h2 id="how-heading">Three steps to a calmer lunch break</h2>
        <p class="home-section__lede">
            SkipLyne keeps the canteen moving by taking the order before the rush starts.
        </p>
    </div>

    <ol class="home-steps">
        <li class="home-step">
            <span class="home-step__number">1</span>
            <h3>Choose your meal</h3>
            <p>Browse today’s menu, filter by category and see exactly how many portions are left.</p>
        </li>
        <li class="home-step">
            <span class="home-step__number">2</span>
            <h3>Pick a pickup time</h3>
            <p>Build your cart, choose a slot that fits your break and confirm your pre-order.</p>
        </li>
        <li class="home-step">
            <span class="home-step__number">3</span>
            <h3>Collect at the counter</h3>
            <p>Watch your order move to Ready for Pickup, then collect it without queueing.</p>
        </li>
    </ol>
</section>

<section class="container home-audiences" aria-labelledby="audiences-heading">
    <div class="home-audiences__head">
        <p class="eyebrow">Built for the whole school</p>
        <h2 id="audiences-heading">One canteen, three simple views</h2>
    </div>

    <div class="home-audience-grid">
        <article class="home-audience">
            <span class="home-audience__icon" aria-hidden="true">&#127891;</span>
            <h3>Students &amp; teachers</h3>
            <p>Pre-order between classes and pick up lunch without losing your break.</p>
        </article>
        <article class="home-audience">
            <span class="home-audience__icon" aria-hidden="true">&#128106;</span>
            <h3>Parents</h3>
            <p>Order a school lunch in advance and know it will be waiting at the counter.</p>
        </article>
        <article class="home-audience">
            <span class="home-audience__icon" aria-hidden="true">&#128104;&#8205;&#127859;</span>
            <h3>Canteen team</h3>
            <p>Run service from a live board that moves each ticket from pending to ready.</p>
        </article>
    </div>
</section>

<section class="container home-cta">
    <div class="home-cta__copy">
        <p class="eyebrow">Lunch, sorted</p>
        <h2>Ready to skip the queue?</h2>
        <p>Sign in to see today’s menu and reserve your pickup slot.</p>
    </div>
    <div class="home-cta__actions">
        <?php if ($currentUser === null): ?>
            <a class="btn btn--primary btn--lg" href="<?= e(url('login')) ?>">Sign in</a>
            <a class="btn btn--ghost btn--lg" href="<?= e(url('register')) ?>">Create account</a>
        <?php else: ?>
            <a class="btn btn--primary btn--lg" href="<?= e($primaryHref) ?>"><?= e($primaryLabel) ?></a>
        <?php endif; ?>
    </div>
</section>

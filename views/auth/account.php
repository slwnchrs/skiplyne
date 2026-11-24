<?php
/**
 * Signed-in landing page.
 *
 * @var array<string, mixed> $user
 * @var string               $roleLabel
 */

use App\Helpers\Sanitizer;

$firstName = strtok((string) $user['full_name'], ' ') ?: (string) $user['full_name'];
$lastLogin = !empty($user['last_login_at'])
    ? date('j M Y, H:i', strtotime((string) $user['last_login_at']))
    : 'Just now';
$memberSince = !empty($user['created_at'])
    ? date('j M Y', strtotime((string) $user['created_at']))
    : 'Today';

$nextSteps = match ((string) $user['role']) {
    'admin' => [
        ['Kitchen queue', 'Jump onto the service board and hand orders to customers.', 'Live'],
        ['Menu management', 'Add, edit, archive and stock food items with image uploads.', 'Live'],
        ['Service shift', 'Record shift start/end times and review the sales graph.', 'Live'],
    ],
    'staff' => [
        ['Kitchen queue', 'Work through the order cards at the pass.', 'Live'],
        ['Touch-friendly controls', 'Large status buttons built for a busy counter.', 'Live'],
        ['Printable invoices', 'Record the actual pickup time when you hand over an order.', 'Live'],
    ],
    default => [
        ['Browse the menu', 'Filter by category and see live stock availability.', 'Live'],
        ['Build a cart', 'Choose quantities and a pickup slot that suits you.', 'Live'],
        ['Order history', 'Open any past receipt and see its kitchen status.', 'Live'],
    ],
};
?>
<div class="container">
    <section class="account-shell" aria-labelledby="account-heading">
        <header class="account-hero">
            <div>
                <p class="eyebrow"><span class="eyebrow__dot" aria-hidden="true"></span> Account overview</p>
                <h1 id="account-heading">Hello, <?= e($firstName) ?>.</h1>
                <p class="account-hero__lede">
                    You are signed in as <strong><?= e($roleLabel) ?></strong>.
                    Your session is active and protected by a rotating CSRF token.
                </p>
                <?php if (in_array((string) $user['role'], ['staff', 'admin'], true)): ?>
                    <div class="hero__actions">
                        <a class="btn btn--primary" href="<?= e(url('staff/queue')) ?>">Open kitchen queue</a>
                    </div>
                <?php endif; ?>
            </div>
            <span class="account-avatar" aria-hidden="true">
                <?= e(mb_strtoupper(mb_substr((string) $user['full_name'], 0, 1))) ?>
            </span>
        </header>

        <dl class="account-facts">
            <div>
                <dt>Email</dt>
                <dd><?= e((string) $user['email']) ?></dd>
            </div>
            <div>
                <dt>Role</dt>
                <dd><span class="badge badge--success"><?= e($roleLabel) ?></span></dd>
            </div>
            <div>
                <dt>Last sign-in</dt>
                <dd><?= e($lastLogin) ?></dd>
            </div>
            <div>
                <dt>Member since</dt>
                <dd><?= e($memberSince) ?></dd>
            </div>
        </dl>

        <div class="account-grid">
            <section class="panel" aria-labelledby="next-heading">
                <div class="panel__head">
                    <div>
                        <p class="panel__eyebrow">Roadmap</p>
                        <h2 id="next-heading">What&rsquo;s coming for you</h2>
                    </div>
                </div>

                <ul class="next-steps">
                    <?php foreach ($nextSteps as [$title, $description, $phase]): ?>
                        <li>
                            <div>
                                <strong><?= e($title) ?></strong>
                                <span><?= e($description) ?></span>
                            </div>
                            <span class="badge badge--neutral"><?= e($phase) ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>

            <aside class="panel" aria-labelledby="session-heading">
                <div class="panel__head">
                    <div>
                        <p class="panel__eyebrow">Session</p>
                        <h2 id="session-heading">Security</h2>
                    </div>
                    <span class="badge badge--success">Active</span>
                </div>

                <ul class="security-list">
                    <li><span aria-hidden="true">&#128274;</span> Password stored with a one-way hash</li>
                    <li><span aria-hidden="true">&#128274;</span> Session id rotated at sign-in</li>
                    <li><span aria-hidden="true">&#128274;</span> Every form checked against your CSRF token</li>
                </ul>

                <form method="post" action="<?= e(url('logout')) ?>" class="account-logout">
                    <?= Sanitizer::csrfField() ?>
                    <button type="submit" class="btn btn--ghost btn--block">Sign out of SkipLyne</button>
                </form>
            </aside>
        </div>
    </section>
</div>

<?php
/**
 * Sign-in screen.
 *
 * @var array<string, string> $errors Field or form-level validation errors.
 * @var array<string, mixed>  $old    Previously submitted, non-secret input.
 */

use App\Helpers\Sanitizer;

$errors = $errors ?? [];
$old = $old ?? [];
?>
<div class="container">
    <section class="auth-shell" aria-labelledby="login-heading">
        <aside class="auth-aside">
            <p class="eyebrow"><span class="eyebrow__dot" aria-hidden="true"></span> Welcome back</p>
            <h1>Skip the queue.<br>Keep the lunch break.</h1>
            <p class="auth-aside__lede">
                Pre-order from today&rsquo;s canteen menu, choose a pickup slot and collect
                your food without standing in line.
            </p>
            <ul class="auth-benefits">
                <li><span aria-hidden="true">&#10003;</span> Live daily stock so you never order a sold-out meal</li>
                <li><span aria-hidden="true">&#10003;</span> A pickup time that fits your timetable</li>
                <li><span aria-hidden="true">&#10003;</span> Order status updates while the kitchen prepares it</li>
            </ul>
        </aside>

        <div class="auth-card">
            <header class="auth-card__head">
                <p class="panel__eyebrow">Account access</p>
                <h2 id="login-heading">Sign in to SkipLyne</h2>
                <p class="muted">Use the school email linked to your canteen account.</p>
            </header>

            <?php if (!empty($errors['form'])): ?>
                <div class="alert alert--error" role="alert"><?= e($errors['form']) ?></div>
            <?php endif; ?>

            <form method="post" action="<?= e(url('login')) ?>" class="form" novalidate>
                <?= Sanitizer::csrfField() ?>

                <div class="form-field<?= isset($errors['email']) ? ' form-field--error' : '' ?>">
                    <label for="email">Email address</label>
                    <input
                        id="email"
                        name="email"
                        type="email"
                        class="input"
                        value="<?= e($old['email'] ?? '') ?>"
                        autocomplete="email"
                        inputmode="email"
                        maxlength="190"
                        required
                        <?= isset($errors['email']) ? 'aria-invalid="true" aria-describedby="email-error"' : '' ?>
                    >
                    <?php if (isset($errors['email'])): ?>
                        <p class="form-error" id="email-error"><?= e($errors['email']) ?></p>
                    <?php endif; ?>
                </div>

                <div class="form-field<?= isset($errors['password']) ? ' form-field--error' : '' ?>">
                    <label for="password">Password</label>
                    <input
                        id="password"
                        name="password"
                        type="password"
                        class="input"
                        autocomplete="current-password"
                        maxlength="72"
                        required
                        <?= isset($errors['password']) ? 'aria-invalid="true" aria-describedby="password-error"' : '' ?>
                    >
                    <?php if (isset($errors['password'])): ?>
                        <p class="form-error" id="password-error"><?= e($errors['password']) ?></p>
                    <?php endif; ?>
                </div>

                <button type="submit" class="btn btn--primary btn--block">Sign in</button>
            </form>

            <p class="auth-switch">
                New to SkipLyne? <a href="<?= e(url('register')) ?>">Create a student or teacher account</a>
            </p>

            <?php if ((string) config('app.env', 'production') !== 'production'): ?>
                <aside class="auth-demo" aria-label="Demo accounts">
                    <p class="auth-demo__title">Demo accounts (after running seeds.sql)</p>
                    <p><code>student@skipline.test</code> &middot; <code>staff@skipline.test</code> &middot; <code>admin@skipline.test</code></p>
                    <p>Password: <code>SkipLyne#2026</code></p>
                </aside>
            <?php endif; ?>
        </div>
    </section>
</div>

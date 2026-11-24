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
<div class="container auth-page">
    <section class="auth-card auth-card--centered" aria-labelledby="login-heading">
        <header class="auth-card__head">
            <a class="auth-brand" href="<?= e(url('/')) ?>" aria-label="SkipLyne home">
                <span class="brand__mark" aria-hidden="true">SL</span>
                <span>SkipLyne</span>
            </a>

            <p class="panel__eyebrow">Account access</p>
            <h1 id="login-heading">Welcome back</h1>
            <p class="muted">
                Sign in with your school email to pre-order today’s canteen menu and skip
                the lunch queue.
            </p>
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
                    placeholder="you@school.edu"
                    required
                    <?= isset($errors['email']) ? 'aria-invalid="true" aria-describedby="email-error"' : '' ?>
                >
                <?php if (isset($errors['email'])): ?>
                    <p class="form-error" id="email-error"><?= e($errors['email']) ?></p>
                <?php endif; ?>
            </div>

            <div class="form-field<?= isset($errors['password']) ? ' form-field--error' : '' ?>">
                <label for="password">Password</label>
                <div class="password-field">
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
                    <button type="button" class="password-field__toggle" data-password-toggle aria-label="Show password" aria-pressed="false">
                        <span aria-hidden="true" data-password-icon>&#128065;</span>
                    </button>
                </div>
                <?php if (isset($errors['password'])): ?>
                    <p class="form-error" id="password-error"><?= e($errors['password']) ?></p>
                <?php endif; ?>
            </div>

            <button type="submit" class="btn btn--primary btn--block btn--lg">Sign in</button>
        </form>

        <p class="auth-switch">
            New to SkipLyne? <a href="<?= e(url('register')) ?>">Create an account</a>
        </p>

        <?php if ((string) config('app.env', 'production') !== 'production'): ?>
            <aside class="auth-demo" aria-label="Demo accounts">
                <p class="auth-demo__title">Demo accounts (after running seeds.sql)</p>
                <p><code>student@skipline.test</code> &middot; <code>staff@skipline.test</code> &middot; <code>admin@skipline.test</code></p>
                <p>Password: <code>SkipLyne#2026</code></p>
            </aside>
        <?php endif; ?>
    </section>
</div>

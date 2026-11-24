<?php
/**
 * Student / teacher registration screen.
 *
 * @var array<string, string> $errors Field or form-level validation errors.
 * @var array<string, mixed>  $old    Previously submitted, non-secret input.
 */

use App\Helpers\Sanitizer;

$errors = $errors ?? [];
$old = $old ?? [];
?>
<div class="container auth-page">
    <section class="auth-card auth-card--centered auth-card--register" aria-labelledby="register-heading">
        <header class="auth-card__head">
            <a class="auth-brand" href="<?= e(url('/')) ?>" aria-label="SkipLyne home">
                <span class="brand__mark" aria-hidden="true">SL</span>
                <span>SkipLyne</span>
            </a>

            <p class="panel__eyebrow">New account</p>
            <h1 id="register-heading">Create your account</h1>
            <p class="muted">
                Students and teachers can register as customers here. Staff and administrator
                accounts are provisioned by the school.
            </p>
        </header>

        <?php if (!empty($errors['form'])): ?>
            <div class="alert alert--error" role="alert"><?= e($errors['form']) ?></div>
        <?php endif; ?>

        <form method="post" action="<?= e(url('register')) ?>" class="form" novalidate>
            <?= Sanitizer::csrfField() ?>

            <div class="form-field<?= isset($errors['full_name']) ? ' form-field--error' : '' ?>">
                <label for="full_name">Full name</label>
                <input
                    id="full_name"
                    name="full_name"
                    type="text"
                    class="input"
                    value="<?= e($old['full_name'] ?? '') ?>"
                    autocomplete="name"
                    maxlength="120"
                    placeholder="e.g. John Kenneth Reside"
                    required
                    <?= isset($errors['full_name']) ? 'aria-invalid="true" aria-describedby="full_name-error"' : '' ?>
                >
                <?php if (isset($errors['full_name'])): ?>
                    <p class="form-error" id="full_name-error"><?= e($errors['full_name']) ?></p>
                <?php endif; ?>
            </div>

            <div class="form-field<?= isset($errors['email']) ? ' form-field--error' : '' ?>">
                <label for="email">School email address</label>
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

            <div class="form-row">
                <div class="form-field<?= isset($errors['password']) ? ' form-field--error' : '' ?>">
                    <label for="password">Password</label>
                    <div class="password-field">
                        <input
                            id="password"
                            name="password"
                            type="password"
                            class="input"
                            autocomplete="new-password"
                            maxlength="72"
                            minlength="8"
                            required
                            aria-describedby="password-hint<?= isset($errors['password']) ? ' password-error' : '' ?>"
                            <?= isset($errors['password']) ? 'aria-invalid="true"' : '' ?>
                        >
                        <button type="button" class="password-field__toggle" data-password-toggle aria-label="Show password" aria-pressed="false">
                            <span aria-hidden="true" data-password-icon>&#128065;</span>
                        </button>
                    </div>
                    <p class="form-hint" id="password-hint">8&ndash;72 characters, including at least one letter and one number.</p>
                    <?php if (isset($errors['password'])): ?>
                        <p class="form-error" id="password-error"><?= e($errors['password']) ?></p>
                    <?php endif; ?>
                </div>

                <div class="form-field<?= isset($errors['password_confirmation']) ? ' form-field--error' : '' ?>">
                    <label for="password_confirmation">Confirm password</label>
                    <div class="password-field">
                        <input
                            id="password_confirmation"
                            name="password_confirmation"
                            type="password"
                            class="input"
                            autocomplete="new-password"
                            maxlength="72"
                            required
                            <?= isset($errors['password_confirmation']) ? 'aria-invalid="true" aria-describedby="password_confirmation-error"' : '' ?>
                        >
                        <button type="button" class="password-field__toggle" data-password-toggle aria-label="Show password" aria-pressed="false">
                            <span aria-hidden="true" data-password-icon>&#128065;</span>
                        </button>
                    </div>
                    <?php if (isset($errors['password_confirmation'])): ?>
                        <p class="form-error" id="password_confirmation-error"><?= e($errors['password_confirmation']) ?></p>
                    <?php endif; ?>
                </div>
            </div>

            <button type="submit" class="btn btn--primary btn--block btn--lg">Create account</button>
        </form>

        <p class="auth-switch">
            Already have an account? <a href="<?= e(url('login')) ?>">Sign in instead</a>
        </p>
    </section>
</div>

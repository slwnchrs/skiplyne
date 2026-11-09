<?php
/**
 * Shared HTTP error page.
 *
 * @var int         $status
 * @var string      $reason
 * @var string      $message
 * @var string|null $detail
 */
?>
<section class="error-shell" aria-labelledby="error-heading">
    <p class="error-shell__code"><?= e((string) $status) ?></p>
    <h1 id="error-heading"><?= e($reason) ?></h1>
    <p class="error-shell__message"><?= e($message) ?></p>

    <?php if ($detail !== null && $detail !== ''): ?>
        <pre class="error-shell__detail" aria-label="Debug details"><?= e($detail) ?></pre>
    <?php endif; ?>

    <div class="error-shell__actions">
        <a class="btn btn--primary" href="<?= e(url('/')) ?>">Back to home</a>
    </div>
</section>

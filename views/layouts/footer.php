<?php
/**
 * Shared page footer / closing layout.
 *
 * @var list<string> $pageScripts Extra script filenames inside assets/js
 */

use App\Helpers\Auth;

$pageScripts = $pageScripts ?? [];
?>
</main>

<footer class="site-footer">
    <div class="container site-footer__inner">
        <p>&copy; <?= e(date('Y')) ?> <?= e((string) config('app.name', 'SkipLyne')) ?>. Built for calmer lunch breaks.</p>
        <p class="site-footer__meta">PHP <?= e(PHP_VERSION) ?></p>
    </div>
</footer>

<div class="confirm-dialog" data-confirm-dialog hidden>
    <div class="confirm-dialog__backdrop" data-confirm-backdrop></div>
    <div
        class="confirm-dialog__card"
        role="dialog"
        aria-modal="true"
        aria-labelledby="confirm-dialog-title"
    >
        <span class="confirm-dialog__icon" data-confirm-icon aria-hidden="true"></span>
        <h2 class="confirm-dialog__title" id="confirm-dialog-title" data-confirm-title></h2>
        <p class="confirm-dialog__message" data-confirm-message></p>
        <div class="confirm-dialog__actions">
            <button type="button" class="btn btn--ghost" data-confirm-cancel>Cancel</button>
            <button type="button" class="btn btn--danger" data-confirm-confirm>Confirm</button>
        </div>
    </div>
</div>

<?php if (Auth::canOrder()): ?>
    <?php
    $cartGlobalConfig = json_encode([
        'storageKey' => \App\Models\Order::cartStorageKey((int) Auth::id()),
        'maxItems' => max(1, (int) config('app.canteen.max_items_per_order', 20)),
        'currencySymbol' => (string) config('app.canteen.currency_symbol', '₱'),
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?: '{}';
    ?>
    <script type="application/json" id="cart-global-config"><?= $cartGlobalConfig ?></script>
    <div class="cart-toast" data-cart-toast role="status" aria-live="polite" hidden></div>
    <script src="<?= e(asset('js/cart.js')) ?>" defer></script>
<?php endif; ?>
<script src="<?= e(asset('js/ui.js')) ?>" defer></script>
<?php foreach ($pageScripts as $script): ?>
    <script src="<?= e(asset('js/' . $script)) ?>" defer></script>
<?php endforeach; ?>
</body>
</html>

<?php
/**
 * Cart and checkout.
 *
 * The server renders the live catalogue, pickup slots and the form shell; the
 * browser owns the cart lines and reconciles them against the catalogue in
 * public/assets/js/cart.js before submitting.
 *
 * @var array<string, array{id: int, name: string, price: float, stock: int, available: bool, category: string}> $catalogue
 * @var array<string, string> $paymentMethods
 * @var string|null $qrImage
 * @var int    $maxItems
 * @var string $storageKey
 * @var string $today
 * @var bool   $shiftActive
 */

use App\Helpers\Sanitizer;

$cartConfig = [
    'storageKey' => $storageKey,
    'maxItems' => $maxItems,
    'currencySymbol' => (string) config('app.canteen.currency_symbol', '₱'),
    'catalogue' => $catalogue,
];

$configJson = json_encode(
    $cartConfig,
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE
) ?: '{}';
?>
<?php if (!$shiftActive): ?>
    <div class="container">
        <div class="alert alert--warning" role="status">
            The staff are about to start their shifts. You may still place this order; it will be prepared as soon as the kitchen opens.
        </div>
    </div>
<?php endif; ?>
<div class="container">
    <header class="page-head">
        <div>
            <p class="eyebrow">
                <span class="eyebrow__dot" aria-hidden="true"></span>
                Checkout &middot; <?= e(date('D j M', strtotime($today))) ?>
            </p>
            <h1>Your lunch cart</h1>
            <p class="page-head__lede">
                Review your items, choose how you will pay and confirm. Your pickup time is
                recorded by staff when you collect the order.
            </p>
        </div>
    </header>

    <div class="cart-layout" data-cart-page>
        <section class="panel cart-panel" aria-labelledby="cart-lines-heading">
            <div class="panel__head">
                <div>
                    <p class="panel__eyebrow">Step 1 of 2</p>
                    <h2 id="cart-lines-heading">Your items</h2>
                </div>
                <span class="badge badge--neutral" data-cart-count hidden>0</span>
            </div>

            <div class="cart-notices" data-cart-notices role="status" aria-live="polite" hidden></div>

            <div class="cart-empty" data-cart-empty hidden>
                <span class="cart-empty__icon" aria-hidden="true">&#128722;</span>
                <h3>Your cart is empty</h3>
                <p class="muted">
                    Browse today&rsquo;s menu and add a few dishes. Sold-out items cannot be
                    added, and everything is checked again when you place the order.
                </p>
                <a class="btn btn--primary" href="<?= e(url('menu')) ?>">Browse the menu</a>
            </div>

            <ul class="cart-lines" data-cart-lines></ul>

            <template id="cart-line-template">
                <li class="cart-line">
                    <div class="cart-line__main">
                        <span class="cart-line__avatar" data-line-initials aria-hidden="true"></span>
                        <div class="cart-line__text">
                            <h3 data-line-name></h3>
                            <p class="cart-line__meta">
                                <span data-line-price></span> each
                                <span class="cart-line__dot" aria-hidden="true">&middot;</span>
                                <span data-line-stock></span>
                            </p>
                        </div>
                    </div>

                    <div class="cart-line__qty" aria-label="Quantity controls">
                        <button type="button" class="qty-btn" data-line-decrease aria-label="Decrease quantity">&minus;</button>
                        <input
                            class="qty-input"
                            type="number"
                            min="1"
                            step="1"
                            inputmode="numeric"
                            data-line-qty
                            aria-label="Quantity"
                        >
                        <button type="button" class="qty-btn" data-line-increase aria-label="Increase quantity">+</button>
                    </div>

                    <div class="cart-line__total">
                        <strong data-line-total></strong>
                        <button type="button" class="link-button" data-line-remove>Remove</button>
                    </div>
                </li>
            </template>
        </section>

        <aside class="panel cart-summary" aria-labelledby="cart-summary-heading">
            <p class="panel__eyebrow">Step 2 of 2</p>
            <h2 id="cart-summary-heading">Payment &amp; total</h2>
            <div class="cart-summary__art">
                <svg viewBox="0 0 220 86" role="img" aria-label="Lunch packed and ready for pickup">
                    <rect x="69" y="12" width="82" height="58" rx="14" fill="#fed7aa"/>
                    <path d="M92 13c0-13 36-13 36 0M87 31h46M87 44h30" fill="none" stroke="#c2410c" stroke-linecap="round" stroke-width="5"/>
                    <circle cx="56" cy="61" r="13" fill="#d1fae5"/>
                    <path d="m50 61 4 4 8-9" fill="none" stroke="#059669" stroke-linecap="round" stroke-linejoin="round" stroke-width="4"/>
                    <path d="m170 25 4-7m12 18 8-2m-31 34 7 6" stroke="#f97316" stroke-linecap="round" stroke-width="4"/>
                </svg>
                <p>Made with care, ready when you collect it.</p>
            </div>

            <dl class="cart-totals">
                <div>
                    <dt>Items</dt>
                    <dd data-cart-summary-count>0</dd>
                </div>
                <div>
                    <dt>Subtotal</dt>
                    <dd data-cart-subtotal><?= e(money(0)) ?></dd>
                </div>
                <div class="cart-totals__grand">
                    <dt>Total</dt>
                    <dd data-cart-total><?= e(money(0)) ?></dd>
                </div>
            </dl>

            <form
                method="post"
                action="<?= e(url('orders')) ?>"
                class="cart-form"
                data-cart-form
            >
                <?= Sanitizer::csrfField() ?>

                <fieldset class="form-field payment-methods">
                    <legend>Mode of payment</legend>
                    <?php $firstPayment = array_key_first($paymentMethods); ?>
                    <?php foreach ($paymentMethods as $value => $label): ?>
                        <label class="payment-option">
                            <input
                                type="radio"
                                name="payment_method"
                                value="<?= e($value) ?>"
                                <?= $value === $firstPayment ? 'checked' : '' ?>
                            >
                            <span><?= e($label) ?></span>
                        </label>
                    <?php endforeach; ?>
                    <?php $qrUrl = $qrImage !== null && $qrImage !== '' ? media_url($qrImage) : null; ?>
                    <?php if ($qrUrl !== null): ?>
                        <div class="payment-qr" data-payment-qr hidden>
                            <img src="<?= e($qrUrl) ?>" alt="Cashless payment QR code">
                            <p class="form-hint">Scan this QR at the counter when you collect your order.</p>
                        </div>
                    <?php else: ?>
                        <p class="form-hint" data-payment-qr hidden>
                            Cashless QR has not been uploaded yet. Choose cash instead.
                        </p>
                    <?php endif; ?>
                </fieldset>

                <div class="form-field">
                    <label for="notes">Notes for the kitchen <span class="muted">(optional)</span></label>
                    <textarea
                        id="notes"
                        name="notes"
                        class="input"
                        rows="3"
                        maxlength="500"
                        placeholder="Allergies, no pepper, cutlery…"
                    ></textarea>
                </div>

                <div data-cart-hidden-lines></div>

                <p class="form-error" data-cart-error hidden></p>

                <button type="submit" class="btn btn--primary btn--block btn--lg" data-cart-submit disabled>
                    Place Pre-Order
                </button>

                <p class="form-hint">
                    You will get an order number and a receipt as soon as it is placed.
                </p>
            </form>

            <p class="muted cart-summary__limit">
                Up to <?= e((string) $maxItems) ?> items per order.
                Prices are confirmed on the server at checkout.
            </p>
        </aside>
    </div>

    <noscript>
        <div class="alert alert--warning">
            Your cart lives in this browser and needs JavaScript to work. Enable JavaScript
            to build a cart and place an order.
        </div>
    </noscript>

    <script type="application/json" id="cart-config"><?= $configJson ?></script>
</div>

<?php
/**
 * Student / teacher menu.
 *
 * @var list<array<string, mixed>>                 $categories
 * @var list<array<string, mixed>>                 $items
 * @var array<string, list<array<string, mixed>>>  $grouped
 * @var array{available: int, low: int, sold_out: int, unavailable: int} $stats
 * @var array{category: string, q: string}         $filters
 * @var array<string, mixed>|null                  $selectedCategory
 * @var string                                     $today
 */

use App\Models\MenuItem;
use App\Helpers\Auth;

$filterUrl = static function (array $overrides = []) use ($filters): string {
    $category = array_key_exists('category', $overrides) ? $overrides['category'] : $filters['category'];
    $search = array_key_exists('q', $overrides) ? $overrides['q'] : $filters['q'];

    $params = array_filter([
        'category' => $category,
        'q' => $search,
    ], static fn (mixed $value): bool => $value !== null && $value !== '');

    return url('menu') . ($params === [] ? '' : '?' . http_build_query($params));
};

$hasFilters = $filters['category'] !== '' || $filters['q'] !== '';
$resultCount = count($items);
$menuCatalogue = [];

foreach ($items as $menuItem) {
    $menuCatalogue[(string) $menuItem['id']] = [
        'id' => (int) $menuItem['id'],
        'name' => (string) $menuItem['name'],
        'price' => (float) $menuItem['price'],
        'stock' => (int) ($menuItem['stock_remaining'] ?? 0),
        'available' => (bool) $menuItem['is_available'],
        'category' => (string) ($menuItem['category_name'] ?? ''),
    ];
}

$menuCatalogueJson = json_encode(
    $menuCatalogue,
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE
) ?: '{}';
$customerName = Auth::name() ?? 'there';
$firstName = explode(' ', trim($customerName))[0] ?: 'there';
$categoryIcon = static function (string $name): string {
    $name = mb_strtolower($name);

    return match (true) {
        str_contains($name, 'breakfast') => '&#127859;',
        str_contains($name, 'rice'), str_contains($name, 'meal'), str_contains($name, 'soup') => '&#127834;',
        str_contains($name, 'snack'), str_contains($name, 'fried') => '&#127839;',
        str_contains($name, 'beverage'), str_contains($name, 'drink'), str_contains($name, 'juice') => '&#129380;',
        default => '&#127869;',
    };
};
?>
<div class="container menu-shell menu-shell--shop">
    <header class="menu-head">
        <div>
            <p class="menu-head__eyebrow">SkipLyne <span>/</span> Today&rsquo;s menu</p>
            <h1><?= $selectedCategory !== null ? e((string) $selectedCategory['name']) : ($filters['q'] !== '' ? 'Search results' : 'All items') ?></h1>
        </div>
        <time class="menu-head__date" datetime="<?= e($today) ?>"><?= e(date('D, j M', strtotime($today))) ?></time>
    </header>

    <section class="menu-promo" aria-labelledby="menu-promo-heading">
        <div class="menu-promo__content">
            <p class="menu-promo__eyebrow">Good food, no waiting</p>
            <h2 id="menu-promo-heading">Hello, <?= e($firstName) ?>!</h2>
            <p>Fast pre-ordering on the counter. Pick your favorites and we&rsquo;ll have lunch ready when you are.</p>
            <a class="menu-promo__button" href="#popular-dishes">Explore the menu <span aria-hidden="true">&rarr;</span></a>
        </div>
        <svg class="menu-promo__art" viewBox="0 0 260 190" role="img" aria-label="A scooter carrying a bag of lunch">
            <circle cx="145" cy="94" r="78" fill="#FDBA74" opacity=".38"/>
            <path d="M53 119h26l24-39h39l26 39h28" fill="none" stroke="#7C2D12" stroke-linecap="round" stroke-linejoin="round" stroke-width="8"/>
            <circle cx="79" cy="131" r="20" fill="#FFF7ED" stroke="#7C2D12" stroke-width="8"/>
            <circle cx="197" cy="131" r="20" fill="#FFF7ED" stroke="#7C2D12" stroke-width="8"/>
            <path d="m100 80 20-30h36l17 30M112 50l-9-13m48 13 9-13M117 65h26" fill="none" stroke="#7C2D12" stroke-linecap="round" stroke-linejoin="round" stroke-width="8"/>
            <path d="M151 45h42l10 35h-54z" fill="#10B981" stroke="#7C2D12" stroke-linejoin="round" stroke-width="6"/>
            <path d="M163 57h18" stroke="#FFF7ED" stroke-linecap="round" stroke-width="5"/>
            <path d="m35 74 9-8m151-28 7-10m23 47 10-2" stroke="#F97316" stroke-linecap="round" stroke-width="5"/>
            <path d="M118 103h20" stroke="#F97316" stroke-linecap="round" stroke-width="7"/>
        </svg>
        <form class="menu-search menu-search--compact menu-promo__search" method="get" action="<?= e(url('menu')) ?>" role="search">
            <?php if ($filters['category'] !== ''): ?>
                <input type="hidden" name="category" value="<?= e($filters['category']) ?>">
            <?php endif; ?>
            <label class="sr-only" for="menu-search">Search the menu</label>
            <input
                class="input menu-search__input"
                id="menu-search"
                type="search"
                name="q"
                value="<?= e($filters['q']) ?>"
                placeholder="Search dishes..."
                maxlength="80"
                autocomplete="off"
            >
            <button class="menu-search__button" type="submit" aria-label="Search">
                <span aria-hidden="true">&#8594;</span>
            </button>
        </form>
    </section>

    <nav class="chip-row menu-chip-row" aria-label="Filter by category">
        <a class="chip <?= $filters['category'] === '' ? 'is-active' : '' ?>"
           href="<?= e($filterUrl(['category' => ''])) ?>"
           <?= $filters['category'] === '' ? 'aria-current="page"' : '' ?>>
            <span class="menu-category__icon" aria-hidden="true">&#127869;</span>
            All items
            <span class="menu-category__arrow" aria-hidden="true">&rsaquo;</span>
        </a>

        <?php foreach ($categories as $category): ?>
            <?php $isActive = $filters['category'] === (string) $category['slug']; ?>
            <a class="chip <?= $isActive ? 'is-active' : '' ?>"
               href="<?= e($filterUrl(['category' => (string) $category['slug']])) ?>"
               <?= $isActive ? 'aria-current="page"' : '' ?>>
                <span class="menu-category__icon" aria-hidden="true"><?= $categoryIcon((string) $category['name']) ?></span>
                <?= e((string) $category['name']) ?>
                <span class="chip__count"><?= e((string) $category['item_count']) ?></span>
                <span class="menu-category__arrow" aria-hidden="true">&rsaquo;</span>
            </a>
        <?php endforeach; ?>
    </nav>

    <div class="menu-shop-layout">
        <div class="menu-shop-main">
            <?php if ($items === []): ?>
                <section class="menu-empty" aria-labelledby="menu-empty-heading">
                    <span class="menu-empty__icon" aria-hidden="true">&#127869;</span>
                    <h2 id="menu-empty-heading">Nothing matches that yet</h2>
                    <p class="muted">Try another search or category.</p>
                    <a class="btn btn--primary" href="<?= e(url('menu')) ?>">Show all items</a>
                </section>
            <?php else: ?>
                <div class="menu-results-head" id="popular-dishes">
                    <div>
                        <p class="panel__eyebrow">Fresh from the canteen</p>
                        <h2><?= $filters['q'] !== '' ? 'Search results' : 'Popular dishes' ?></h2>
                    </div>
                    <span class="muted"><?= e((string) $resultCount) ?> item<?= $resultCount === 1 ? '' : 's' ?></span>
                </div>
                <div class="menu-grid menu-grid--shop">
                    <?php foreach ($items as $item): ?>
                            <?php
                            [$badgeClass, $badgeText] = match ($item['stock_state']) {
                                MenuItem::STOCK_AVAILABLE => [
                                    'shop-card__status--available',
                                    'Available',
                                ],
                                MenuItem::STOCK_LOW => [
                                    'shop-card__status--low',
                                    'Only ' . $item['stock_remaining'] . ' left',
                                ],
                                MenuItem::STOCK_OUT => ['shop-card__status--out', 'Sold out'],
                                default => ['shop-card__status--out', 'Not stocked'],
                            };

                            $foodIcon = $categoryIcon((string) ($item['category_name'] ?? $item['name']));
                            $imageUrl = media_url((string) ($item['image_path'] ?? ''));
                            ?>
                            <article class="shop-card <?= $item['is_available'] ? '' : 'shop-card--unavailable' ?>">
                                <div class="shop-card__media">
                                    <?php if ($imageUrl !== null): ?>
                                        <img
                                            src="<?= e($imageUrl) ?>"
                                            alt=""
                                            loading="lazy"
                                            decoding="async"
                                        >
                                    <?php else: ?>
                                        <span class="shop-card__placeholder" aria-hidden="true"><?= $foodIcon ?></span>
                                    <?php endif; ?>
                                    <span class="shop-card__status <?= e($badgeClass) ?>"><?= e($badgeText) ?></span>
                                </div>

                                <div class="shop-card__body">
                                    <h3><?= e((string) $item['name']) ?></h3>
                                    <div class="shop-card__footer">
                                        <strong><?= e(money($item['price'])) ?></strong>
                                        <button
                                            type="button"
                                            class="shop-card__add"
                                            data-cart-add
                                            data-item-id="<?= e((string) $item['id']) ?>"
                                            data-item-name="<?= e((string) $item['name']) ?>"
                                            data-item-price="<?= e(number_format((float) $item['price'], 2, '.', '')) ?>"
                                            data-item-stock="<?= e((string) ($item['stock_remaining'] ?? 0)) ?>"
                                            data-item-category="<?= e((string) ($item['category_name'] ?? '')) ?>"
                                            <?= $item['is_available'] ? '' : 'disabled' ?>
                                            aria-label="<?= e(($item['is_available'] ? 'Add ' : 'Unavailable: ') . (string) $item['name']) ?>"
                                        >
                                            <?php if ($item['is_available']): ?>
                                                <span aria-hidden="true">+</span>
                                                <span class="sr-only">Add</span>
                                            <?php else: ?>
                                                <span class="shop-card__sold-out">Sold out</span>
                                            <?php endif; ?>
                                        </button>
                                    </div>
                                </div>
                            </article>
                        <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <aside class="menu-cart-rail" data-menu-cart aria-label="Current order">
            <div class="menu-cart-rail__head">
                <div>
                    <p class="panel__eyebrow">Your order</p>
                    <h2>Invoice</h2>
                </div>
                <span class="menu-cart-rail__count" data-menu-cart-count>0</span>
            </div>

            <div class="menu-cart-rail__empty" data-menu-cart-empty>
                <span aria-hidden="true">&#128722;</span>
                <p>No items yet</p>
            </div>
            <ul class="menu-cart-rail__lines" data-menu-cart-lines></ul>

            <template id="menu-cart-line-template">
                <li class="menu-cart-line" data-menu-cart-id>
                    <span class="menu-cart-line__avatar" data-menu-line-initials aria-hidden="true"></span>
                    <div class="menu-cart-line__body">
                        <strong data-menu-line-name></strong>
                        <span data-menu-line-price></span>
                    </div>
                    <div class="menu-cart-line__qty">
                        <button type="button" data-menu-line-decrease aria-label="Decrease quantity">&minus;</button>
                        <span data-menu-line-qty></span>
                        <button type="button" data-menu-line-increase aria-label="Increase quantity">+</button>
                    </div>
                </li>
            </template>

            <dl class="menu-cart-rail__totals">
                <div>
                    <dt>Items</dt>
                    <dd data-menu-cart-quantity>0</dd>
                </div>
                <div class="menu-cart-rail__grand">
                    <dt>Total</dt>
                    <dd data-menu-cart-total><?= e(money(0)) ?></dd>
                </div>
            </dl>

            <a class="menu-cart-rail__checkout" href="<?= e(url('cart')) ?>">
                View cart &amp; checkout
                <span aria-hidden="true">&rarr;</span>
            </a>
        </aside>
    </div>

    <script type="application/json" id="cart-config"><?= $menuCatalogueJson ?></script>
</div>

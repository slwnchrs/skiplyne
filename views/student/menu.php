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
?>
<div class="container menu-shell">
    <header class="page-head menu-head">
        <div>
            <p class="eyebrow"><span class="eyebrow__dot" aria-hidden="true"></span> Live canteen menu</p>
            <h1>Today&rsquo;s menu</h1>
            <p class="page-head__lede">
                Freshly served on <time datetime="<?= e($today) ?>"><?= e(date('l, j F Y', strtotime($today))) ?></time>.
                Stock updates as orders come in.
            </p>
        </div>
        <div class="menu-head__meta" aria-label="Today's availability">
            <span class="pill pill--success"><?= e((string) $stats['available']) ?> available</span>
            <?php if ($stats['low'] > 0): ?>
                <span class="pill pill--warning"><?= e((string) $stats['low']) ?> low stock</span>
            <?php endif; ?>
            <span class="pill pill--danger"><?= e((string) ($stats['sold_out'] + $stats['unavailable'])) ?> sold out</span>
            <a class="btn btn--primary btn--sm" href="<?= e(url('cart')) ?>">Open cart</a>
        </div>
    </header>

    <section class="menu-toolbar" aria-label="Search and filter the menu">
        <form class="menu-search" method="get" action="<?= e(url('menu')) ?>" role="search">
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
                placeholder="Search dishes, drinks or snacks…"
                maxlength="80"
                autocomplete="off"
            >
            <button class="btn btn--primary" type="submit">Search</button>

            <?php if ($hasFilters): ?>
                <a class="btn btn--ghost" href="<?= e(url('menu')) ?>">Clear</a>
            <?php endif; ?>
        </form>

        <nav class="chip-row" aria-label="Filter by category">
            <a class="chip <?= $filters['category'] === '' ? 'is-active' : '' ?>"
               href="<?= e($filterUrl(['category' => ''])) ?>"
               <?= $filters['category'] === '' ? 'aria-current="page"' : '' ?>>
                All
            </a>

            <?php foreach ($categories as $category): ?>
                <?php $isActive = $filters['category'] === (string) $category['slug']; ?>
                <a class="chip <?= $isActive ? 'is-active' : '' ?>"
                   href="<?= e($filterUrl(['category' => (string) $category['slug']])) ?>"
                   <?= $isActive ? 'aria-current="page"' : '' ?>>
                    <?= e((string) $category['name']) ?>
                    <span class="chip__count"><?= e((string) $category['item_count']) ?></span>
                </a>
            <?php endforeach; ?>
        </nav>
    </section>

    <div class="menu-results-head">
        <h2>
            <?php if ($selectedCategory !== null): ?>
                <?= e((string) $selectedCategory['name']) ?>
            <?php elseif ($filters['q'] !== ''): ?>
                Results for &ldquo;<?= e($filters['q']) ?>&rdquo;
            <?php else: ?>
                Everything on the counter
            <?php endif; ?>
        </h2>
        <span class="muted"><?= e((string) $resultCount) ?> item<?= $resultCount === 1 ? '' : 's' ?></span>
    </div>

    <?php if ($items === []): ?>
        <section class="panel menu-empty" aria-labelledby="menu-empty-heading">
            <span class="menu-empty__icon" aria-hidden="true">&#127869;</span>
            <h2 id="menu-empty-heading">Nothing matches that yet</h2>
            <p class="muted">
                Try a different search term or category. If the counter looks empty,
                the kitchen may still be publishing today&rsquo;s menu.
            </p>
            <a class="btn btn--primary" href="<?= e(url('menu')) ?>">Show the whole menu</a>
        </section>
    <?php else: ?>
        <div class="menu-groups">
            <?php foreach ($grouped as $groupName => $groupItems): ?>
                <section class="menu-group" aria-labelledby="group-<?= e(md5((string) $groupName)) ?>">
                    <div class="menu-group__head">
                        <h2 id="group-<?= e(md5((string) $groupName)) ?>"><?= e((string) $groupName) ?></h2>
                        <span class="muted"><?= e((string) count($groupItems)) ?> choice<?= count($groupItems) === 1 ? '' : 's' ?></span>
                    </div>

                    <div class="menu-grid">
                        <?php foreach ($groupItems as $item): ?>
                            <?php
                            [$badgeClass, $badgeText] = match ($item['stock_state']) {
                                MenuItem::STOCK_AVAILABLE => [
                                    'badge--success',
                                    'Available · ' . $item['stock_remaining'] . ' left',
                                ],
                                MenuItem::STOCK_LOW => [
                                    'badge--warning',
                                    'Only ' . $item['stock_remaining'] . ' left',
                                ],
                                MenuItem::STOCK_OUT => ['badge--danger', 'Sold Out'],
                                default => ['badge--neutral', 'Not available today'],
                            };

                            $initials = mb_strtoupper(mb_substr((string) $item['name'], 0, 2));
                            $imageUrl = media_url((string) ($item['image_path'] ?? ''));
                            ?>
                            <article class="menu-card <?= $item['is_available'] ? '' : 'menu-card--unavailable' ?>">
                                <div class="menu-card__media">
                                    <?php if ($imageUrl !== null): ?>
                                        <img
                                            src="<?= e($imageUrl) ?>"
                                            alt=""
                                            loading="lazy"
                                            decoding="async"
                                        >
                                    <?php else: ?>
                                        <span class="menu-card__placeholder" aria-hidden="true"><?= e($initials) ?></span>
                                    <?php endif; ?>
                                    <?php if (!empty($item['category_name'])): ?>
                                        <span class="menu-card__category"><?= e((string) $item['category_name']) ?></span>
                                    <?php endif; ?>
                                </div>

                                <div class="menu-card__body">
                                    <div class="menu-card__top">
                                        <h3><?= e((string) $item['name']) ?></h3>
                                        <p class="menu-card__price"><?= e(money($item['price'])) ?></p>
                                    </div>

                                    <?php if (!empty($item['description'])): ?>
                                        <p class="menu-card__description">
                                            <?= nl2br(e((string) $item['description'])) ?>
                                        </p>
                                    <?php else: ?>
                                        <p class="menu-card__description muted">Freshly prepared at the canteen counter.</p>
                                    <?php endif; ?>

                                    <div class="menu-card__footer">
                                        <span class="badge <?= e($badgeClass) ?>"><?= e($badgeText) ?></span>

                                        <button
                                            type="button"
                                            class="btn btn--primary btn--sm"
                                            data-cart-add
                                            data-item-id="<?= e((string) $item['id']) ?>"
                                            data-item-name="<?= e((string) $item['name']) ?>"
                                            data-item-price="<?= e(number_format((float) $item['price'], 2, '.', '')) ?>"
                                            data-item-stock="<?= e((string) ($item['stock_remaining'] ?? 0)) ?>"
                                            data-item-category="<?= e((string) ($item['category_name'] ?? '')) ?>"
                                            <?= $item['is_available'] ? '' : 'disabled' ?>
                                        >
                                            <?= $item['is_available'] ? 'Add to cart' : 'Sold Out' ?>
                                        </button>
                                    </div>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

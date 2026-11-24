<?php
/**
 * Signed-in landing page.
 *
 * @var array<string, mixed> $user
 * @var string               $roleLabel
 * @var list<array<string, mixed>> $menuItems
 * @var list<int> $popularItemIds
 */

use App\Helpers\Sanitizer;
use App\Models\MenuItem;

$menuItems = $menuItems ?? [];
$popularItemIds = $popularItemIds ?? [];
$popularItems = array_fill_keys($popularItemIds, true);
$firstName = strtok((string) $user['full_name'], ' ') ?: (string) $user['full_name'];
$lastLogin = !empty($user['last_login_at'])
    ? date('j M Y, H:i', strtotime((string) $user['last_login_at']))
    : 'Just now';
$memberSince = !empty($user['created_at'])
    ? date('j M Y', strtotime((string) $user['created_at']))
    : 'Today';
$stockCategories = [];
$popularItemCount = 0;
$stockCounts = [
    MenuItem::STOCK_AVAILABLE => 0,
    MenuItem::STOCK_LOW => 0,
    MenuItem::STOCK_OUT => 0,
    MenuItem::STOCK_UNAVAILABLE => 0,
];

foreach ($menuItems as $item) {
    $categorySlug = (string) ($item['category_slug'] ?? '');
    $categoryKey = $categorySlug !== '' ? $categorySlug : '__uncategorized';
    $stockCategories[$categoryKey] = (string) ($item['category_name'] ?? 'Uncategorised');
    $stockCounts[(string) $item['stock_state']]++;

    if (isset($popularItems[(int) $item['id']])) {
        $popularItemCount++;
    }
}

asort($stockCategories, SORT_NATURAL | SORT_FLAG_CASE);

$nextSteps = match ((string) $user['role']) {
    'admin' => [
        ['Kitchen queue', 'Jump onto the service board and hand orders to customers.', 'Live'],
        ['Menu management', 'Add, edit, archive and stock food items with image uploads.', 'Live'],
        ['Service shift', 'Record shift start/end times and review the sales graph.', 'Live'],
    ],
    'staff' => [],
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
            <section
                class="panel"
                aria-labelledby="<?= (string) $user['role'] === 'staff' ? 'stock-heading' : 'next-heading' ?>"
                <?= (string) $user['role'] === 'staff' ? 'data-staff-stock' : '' ?>
            >
                <div class="panel__head">
                    <div>
                        <?php if ((string) $user['role'] === 'staff'): ?>
                            <p class="panel__eyebrow">Kitchen</p>
                            <h2 id="stock-heading">Current item stock</h2>
                        <?php else: ?>
                            <p class="panel__eyebrow">Account</p>
                            <h2 id="next-heading">Quick links</h2>
                        <?php endif; ?>
                    </div>
                </div>

                <?php if ((string) $user['role'] === 'staff'): ?>
                    <?php if ($menuItems === []): ?>
                        <p class="muted">There are no active menu items right now.</p>
                    <?php else: ?>
                        <div class="staff-stock-summary" aria-label="Stock status summary">
                            <span class="badge badge--success">Available <?= e((string) $stockCounts[MenuItem::STOCK_AVAILABLE]) ?></span>
                            <span class="badge badge--warning">Low <?= e((string) $stockCounts[MenuItem::STOCK_LOW]) ?></span>
                            <span class="badge badge--danger">Sold out <?= e((string) $stockCounts[MenuItem::STOCK_OUT]) ?></span>
                            <span class="badge badge--neutral">Not stocked <?= e((string) $stockCounts[MenuItem::STOCK_UNAVAILABLE]) ?></span>
                        </div>
                        <p class="staff-stock-mode" data-stock-mode aria-live="polite">
                            <?php if ($popularItemCount > 0): ?>
                                Showing the <?= e((string) $popularItemCount) ?> most frequently ordered item<?= $popularItemCount === 1 ? '' : 's' ?>. Search or filter to find other items.
                            <?php else: ?>
                                No order history to rank items yet. Showing all active items.
                            <?php endif; ?>
                        </p>

                        <div class="staff-stock-controls" data-stock-controls hidden>
                            <div class="form-field">
                                <label for="stock-search">Search items</label>
                                <input
                                    class="input"
                                    id="stock-search"
                                    type="search"
                                    placeholder="Search by item or category"
                                    autocomplete="off"
                                    data-stock-search
                                >
                            </div>
                            <div class="form-field">
                                <label for="stock-category">Category</label>
                                <select class="input" id="stock-category" data-stock-category>
                                    <option value="">All categories</option>
                                    <?php foreach ($stockCategories as $categoryKey => $categoryName): ?>
                                        <option value="<?= e($categoryKey) ?>"><?= e($categoryName) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-field">
                                <label for="stock-status">Stock status</label>
                                <select class="input" id="stock-status" data-stock-status>
                                    <option value="">All statuses</option>
                                    <option value="<?= e(MenuItem::STOCK_AVAILABLE) ?>">Available</option>
                                    <option value="<?= e(MenuItem::STOCK_LOW) ?>">Low stock</option>
                                    <option value="<?= e(MenuItem::STOCK_OUT) ?>">Sold out</option>
                                    <option value="<?= e(MenuItem::STOCK_UNAVAILABLE) ?>">Not stocked</option>
                                </select>
                            </div>
                            <button class="btn btn--ghost btn--sm" type="button" data-stock-reset>Reset filters</button>
                        </div>

                        <p class="staff-stock-count" data-stock-count aria-live="polite">
                            <?= e((string) count($menuItems)) ?> active item<?= count($menuItems) === 1 ? '' : 's' ?>
                        </p>
                        <ul class="staff-stock-list" data-stock-list tabindex="0" aria-label="Active menu item stock">
                            <?php foreach ($menuItems as $item): ?>
                                <?php
                                [$stockClass, $stockText] = match ($item['stock_state']) {
                                    MenuItem::STOCK_AVAILABLE => ['badge--success', $item['stock_remaining'] . ' left'],
                                    MenuItem::STOCK_LOW => ['badge--warning', 'Low: ' . $item['stock_remaining'] . ' left'],
                                    MenuItem::STOCK_OUT => ['badge--danger', 'Sold out'],
                                    default => ['badge--neutral', 'Not stocked'],
                                };
                                $categorySlug = (string) ($item['category_slug'] ?? '');
                                ?>
                                <?php $isPopular = isset($popularItems[(int) $item['id']]); ?>
                                <li
                                    class="staff-stock-item"
                                    data-stock-item
                                    data-popular="<?= $isPopular ? '1' : '0' ?>"
                                    data-category="<?= e($categorySlug !== '' ? $categorySlug : '__uncategorized') ?>"
                                    data-stock-state="<?= e((string) $item['stock_state']) ?>"
                                    data-search="<?= e(mb_strtolower((string) $item['name'] . ' ' . (string) ($item['category_name'] ?? 'Uncategorised'))) ?>"
                                >
                                    <div class="staff-stock-item__details">
                                        <strong><?= e((string) $item['name']) ?></strong>
                                        <span><?= e((string) ($item['category_name'] ?? 'Uncategorised')) ?></span>
                                    </div>
                                    <div class="staff-stock-item__badges">
                                        <?php if ($isPopular): ?>
                                            <span class="badge badge--info">Popular</span>
                                        <?php endif; ?>
                                        <span class="badge <?= e($stockClass) ?>"><?= e($stockText) ?></span>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                        <p class="staff-stock-empty" data-stock-empty hidden>No items match those filters.</p>
                    <?php endif; ?>
                <?php else: ?>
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
                <?php endif; ?>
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

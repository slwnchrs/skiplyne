<?php
/**
 * Admin daily inventory.
 *
 * @var string $date
 * @var list<array<string, mixed>> $items
 * @var array{tracked_items: int, total_stock: int, remaining_stock: int, sold_out: int, low_stock: int} $summary
 * @var int $untracked
 * @var array<string, string> $errors
 * @var array<string, mixed> $old
 */

use App\Helpers\Sanitizer;
use App\Models\MenuItem;

$oldStocks = is_array($old['stocks'] ?? null) ? $old['stocks'] : [];
$oldThresholds = is_array($old['thresholds'] ?? null) ? $old['thresholds'] : [];

$stockValue = static function (array $item) use ($oldStocks): string {
    if (array_key_exists($item['id'], $oldStocks)) {
        return (string) $oldStocks[$item['id']];
    }

    return $item['stock_total'] === null ? '' : (string) $item['stock_total'];
};

$thresholdValue = static function (array $item) use ($oldThresholds): string {
    if (array_key_exists($item['id'], $oldThresholds)) {
        return (string) $oldThresholds[$item['id']];
    }

    return $item['low_stock_threshold'] !== null ? (string) $item['low_stock_threshold'] : '5';
};
?>
<div class="container admin-shell">
    <header class="page-head admin-head">
        <div>
            <p class="eyebrow"><span class="eyebrow__dot" aria-hidden="true"></span> Admin &middot; inventory</p>
            <h1>Daily inventory</h1>
            <p class="page-head__lede">
                Set how many portions are available for each service day. Saving a new
                limit keeps portions already sold marked as consumed.
            </p>
        </div>

        <nav class="admin-tabs" aria-label="Admin sections">
            <a class="admin-tab" href="<?= e(url('admin')) ?>">Dashboard</a>
            <a class="admin-tab" href="<?= e(url('admin/menu')) ?>">Menu Items</a>
            <a class="admin-tab is-active" href="<?= e(url('admin/inventory')) ?>" aria-current="page">Daily Inventory</a>
        </nav>
    </header>

    <section class="panel inventory-toolbar" aria-labelledby="inventory-date-heading">
        <div class="panel__head">
            <div>
                <p class="panel__eyebrow">Service date</p>
                <h2 id="inventory-date-heading"><?= e(date('l, j F Y', strtotime($date))) ?></h2>
            </div>

            <form class="date-picker" method="get" action="<?= e(url('admin/inventory')) ?>">
                <label for="inventory-date">Choose a date</label>
                <input
                    class="input"
                    id="inventory-date"
                    name="date"
                    type="date"
                    value="<?= e($date) ?>"
                    required
                >
                <button class="btn btn--ghost" type="submit">View</button>
            </form>
        </div>

        <dl class="admin-stats admin-stats--inline" aria-label="Stock summary">
            <div class="admin-stat">
                <dt>Tracked items</dt>
                <dd><?= e((string) $summary['tracked_items']) ?></dd>
            </div>
            <div class="admin-stat">
                <dt>Portions remaining</dt>
                <dd><?= e((string) $summary['remaining_stock']) ?></dd>
            </div>
            <div class="admin-stat admin-stat--warning">
                <dt>Low stock</dt>
                <dd><?= e((string) $summary['low_stock']) ?></dd>
            </div>
            <div class="admin-stat admin-stat--danger">
                <dt>Sold out</dt>
                <dd><?= e((string) $summary['sold_out']) ?></dd>
            </div>
        </dl>

        <?php if ($untracked > 0): ?>
            <p class="inventory-hint">
                <span class="badge badge--neutral"><?= e((string) $untracked) ?> not stocked</span>
                Active items without a row for this date cannot be ordered.
            </p>
        <?php endif; ?>
    </section>

    <?php if (!empty($errors['form'])): ?>
        <div class="alert alert--error" role="alert"><?= e($errors['form']) ?></div>
    <?php endif; ?>

    <?php if ($items === []): ?>
        <section class="panel admin-empty">
            <h2>No active menu items yet</h2>
            <p class="muted">Add items to the menu before setting daily stock limits.</p>
            <a class="btn btn--primary" href="<?= e(url('admin/menu')) ?>">Open menu management</a>
        </section>
    <?php else: ?>
        <form method="post" action="<?= e(url('admin/inventory')) ?>" class="inventory-form">
            <?= Sanitizer::csrfField() ?>
            <input type="hidden" name="inventory_date" value="<?= e($date) ?>">

            <div class="table-wrap">
                <table class="route-table admin-table inventory-table">
                    <thead>
                        <tr>
                            <th scope="col">Item</th>
                            <th scope="col">Sold / Reserved</th>
                            <th scope="col">Stock limit</th>
                            <th scope="col">Remaining</th>
                            <th scope="col">Low at</th>
                            <th scope="col">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($items as $item): ?>
                            <?php
                            $itemId = (int) $item['id'];
                            $consumed = $item['stock_total'] === null
                                ? null
                                : max(0, (int) $item['stock_total'] - (int) $item['stock_remaining']);

                            [$stateClass, $stateText] = match ($item['stock_state']) {
                                MenuItem::STOCK_AVAILABLE => ['badge--success', 'Available'],
                                MenuItem::STOCK_LOW => ['badge--warning', 'Low stock'],
                                MenuItem::STOCK_OUT => ['badge--danger', 'Sold out'],
                                default => ['badge--neutral', 'Not stocked'],
                            };

                            $thumbUrl = media_url((string) ($item['image_path'] ?? ''));
                            ?>
                            <tr>
                                <td>
                                    <div class="admin-item">
                                        <span class="admin-thumb">
                                            <?php if ($thumbUrl !== null): ?>
                                                <img src="<?= e($thumbUrl) ?>" alt="" loading="lazy">
                                            <?php else: ?>
                                                <span aria-hidden="true"><?= e(mb_strtoupper(mb_substr((string) $item['name'], 0, 2))) ?></span>
                                            <?php endif; ?>
                                        </span>
                                        <span class="admin-item__text">
                                            <strong><?= e((string) $item['name']) ?></strong>
                                            <small><?= e((string) ($item['category_name'] ?? 'Uncategorised')) ?></small>
                                        </span>
                                    </div>
                                </td>
                                <td>
                                    <?php if ($consumed === null): ?>
                                        <span class="muted">&mdash;</span>
                                    <?php else: ?>
                                        <strong><?= e((string) $consumed) ?></strong>
                                        <span class="muted">sold</span>
                                    <?php endif; ?>
                                </td>
                                <td class="inventory-input-cell">
                                    <label class="sr-only" for="stock-<?= e((string) $itemId) ?>">
                                        Stock limit for <?= e((string) $item['name']) ?>
                                    </label>
                                    <input
                                        class="input input--number <?= isset($errors['stocks.' . $itemId]) ? 'input--invalid' : '' ?>"
                                        id="stock-<?= e((string) $itemId) ?>"
                                        name="stocks[<?= e((string) $itemId) ?>]"
                                        type="number"
                                        min="0"
                                        max="100000"
                                        step="1"
                                        inputmode="numeric"
                                        value="<?= e($stockValue($item)) ?>"
                                        placeholder="0"
                                    >
                                    <?php if (isset($errors['stocks.' . $itemId])): ?>
                                        <p class="form-error"><?= e($errors['stocks.' . $itemId]) ?></p>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($item['stock_remaining'] === null): ?>
                                        <span class="badge badge--neutral">Not stocked</span>
                                    <?php else: ?>
                                        <span class="inventory-remaining">
                                            <strong><?= e((string) $item['stock_remaining']) ?></strong>
                                            <span class="muted">/ <?= e((string) $item['stock_total']) ?></span>
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td class="inventory-input-cell inventory-input-cell--small">
                                    <label class="sr-only" for="threshold-<?= e((string) $itemId) ?>">
                                        Low stock threshold for <?= e((string) $item['name']) ?>
                                    </label>
                                    <input
                                        class="input input--number <?= isset($errors['thresholds.' . $itemId]) ? 'input--invalid' : '' ?>"
                                        id="threshold-<?= e((string) $itemId) ?>"
                                        name="thresholds[<?= e((string) $itemId) ?>]"
                                        type="number"
                                        min="0"
                                        max="1000"
                                        step="1"
                                        inputmode="numeric"
                                        value="<?= e($thresholdValue($item)) ?>"
                                    >
                                    <?php if (isset($errors['thresholds.' . $itemId])): ?>
                                        <p class="form-error"><?= e($errors['thresholds.' . $itemId]) ?></p>
                                    <?php endif; ?>
                                </td>
                                <td><span class="badge <?= e($stateClass) ?>"><?= e($stateText) ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="inventory-actions">
                <p class="form-hint">
                    Leave a stock limit blank to keep it unchanged. Enter <strong>0</strong> to mark
                    an item as sold out for this date.
                </p>
                <button class="btn btn--primary btn--lg" type="submit">Update Daily Stock</button>
            </div>
        </form>
    <?php endif; ?>
</div>

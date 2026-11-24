<?php
/**
 * Admin menu management: item form, category panel and catalogue table.
 *
 * Stock limits live here now (the daily inventory screen was retired) and the
 * edit form opens as a dropdown panel under the selected row.
 *
 * @var list<array<string, mixed>> $items
 * @var list<array<string, mixed>> $categories
 * @var array{total: int, active: int, archived: int, low: int, sold_out: int, not_stocked: int} $stats
 * @var array{mode: string, item: array<string, mixed>|null, errors: array<string, string>, old: array<string, mixed>} $form
 * @var array<string, mixed>|null $categoryToEdit
 * @var bool   $showCategoryForm
 * @var string $today
 */

use App\Helpers\Sanitizer;
use App\Models\MenuItem;

$old = $form['old'];
$editingItem = $form['item'];
$isEdit = $form['mode'] === 'edit' && is_array($editingItem);
$errors = $form['errors'];

$field = static function (string $key, mixed $default = '') use ($old, $editingItem): mixed {
    if (array_key_exists($key, $old)) {
        return $old[$key];
    }

    if (is_array($editingItem) && array_key_exists($key, $editingItem)) {
        return $editingItem[$key];
    }

    return $default;
};

$errorFor = static fn (string $key): string => (string) ($errors[$key] ?? '');
$checked = static fn (bool $condition): string => $condition ? 'checked' : '';
$selected = static fn (bool $condition): string => $condition ? 'selected' : '';

$rawPrice = $field('price', '');
$priceValue = $rawPrice === '' || $rawPrice === null
    ? ''
    : number_format((float) $rawPrice, 2, '.', '');

$isActive = array_key_exists('is_active', $old)
    ? (bool) $old['is_active']
    : (is_array($editingItem) ? (bool) $editingItem['is_active'] : true);

$currentImage = is_array($editingItem) ? media_url((string) ($editingItem['image_path'] ?? '')) : null;
$formAction = $isEdit ? url('admin/menu/' . $editingItem['id']) : url('admin/menu');

$categoryForm = $categoryToEdit;
$categoryAction = is_array($categoryForm)
    ? url('admin/categories/' . $categoryForm['id'])
    : url('admin/categories');

/* Create forms start collapsed; a plus button reveals them. Validation
   failures and "edit category" requests reopen the relevant form. */
$keepFormOpen = $errors !== [] || (bool) ($form['open'] ?? false);
$categoryFormOpen = is_array($categoryForm) || (bool) ($showCategoryForm ?? false);

/**
 * Render the editable fields shared by the create drawer and the row dropdowns.
 *
 * @param array<string, mixed>|null $item
 */
$renderFields = static function (?array $item) use ($field, $errorFor, $selected, $checked, $categories, $isEdit, $errors, $old): void {
    $source = $isEdit && is_array($item) ? $item : null;
    $value = static function (string $key, mixed $default = '') use ($source, $old, $field): mixed {
        if ($source !== null && $old === []) {
            return $field($key, $item[$key] ?? $default);
        }

        return $field($key, $default);
    };

    $price = $value('price', '');
    $priceText = $price === '' || $price === null ? '' : number_format((float) $price, 2, '.', '');
    $localActive = array_key_exists('is_active', $old)
        ? (bool) $old['is_active']
        : ($source !== null ? (bool) $source['is_active'] : true);
    ?>
    <div class="admin-form-row">
        <div class="form-field <?= $errorFor('name') !== '' ? 'form-field--error' : '' ?>">
            <label for="item-name-<?= $source !== null ? (int) $source['id'] : 'new' ?>">Item name</label>
            <input
                class="input"
                id="item-name-<?= $source !== null ? (int) $source['id'] : 'new' ?>"
                name="name"
                type="text"
                maxlength="150"
                required
                value="<?= e((string) $value('name', '')) ?>"
                placeholder="e.g. Jollof rice with chicken"
            >
            <?php if ($errorFor('name') !== ''): ?>
                <p class="form-error"><?= e($errorFor('name')) ?></p>
            <?php endif; ?>
        </div>

        <div class="form-field <?= $errorFor('category_id') !== '' ? 'form-field--error' : '' ?>">
            <label for="item-category-<?= $source !== null ? (int) $source['id'] : 'new' ?>">Category</label>
            <select class="input" id="item-category-<?= $source !== null ? (int) $source['id'] : 'new' ?>" name="category_id">
                <option value="">Uncategorised</option>
                <?php $selectedCategoryId = $value('category_id', null); ?>
                <?php foreach ($categories as $category): ?>
                    <option
                        value="<?= e((string) $category['id']) ?>"
                        <?= $selected($selectedCategoryId !== null && (int) $selectedCategoryId === (int) $category['id']) ?>
                    >
                        <?= e((string) $category['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <?php if ($errorFor('category_id') !== ''): ?>
                <p class="form-error"><?= e($errorFor('category_id')) ?></p>
            <?php endif; ?>
        </div>
    </div>

    <div class="admin-form-row">
        <div class="form-field <?= $errorFor('price') !== '' ? 'form-field--error' : '' ?>">
            <label for="item-price-<?= $source !== null ? (int) $source['id'] : 'new' ?>">Price (<?= e((string) config('app.canteen.currency', 'PHP')) ?>)</label>
            <input
                class="input"
                id="item-price-<?= $source !== null ? (int) $source['id'] : 'new' ?>"
                name="price"
                type="number"
                min="0"
                max="9999999.99"
                step="0.01"
                inputmode="decimal"
                required
                value="<?= e($priceText) ?>"
                placeholder="450.00"
            >
            <?php if ($errorFor('price') !== ''): ?>
                <p class="form-error"><?= e($errorFor('price')) ?></p>
            <?php endif; ?>
        </div>
    </div>

    <div class="admin-form-row">
        <div class="form-field <?= $errorFor('stock_total') !== '' ? 'form-field--error' : '' ?>">
            <label for="item-stock-<?= $source !== null ? (int) $source['id'] : 'new' ?>">Stock limit</label>
            <input
                class="input"
                id="item-stock-<?= $source !== null ? (int) $source['id'] : 'new' ?>"
                name="stock_total"
                type="number"
                min="0"
                max="100000"
                step="1"
                value="<?= e((string) $value('stock_total', 0)) ?>"
            >
            <?php if ($errorFor('stock_total') !== ''): ?>
                <p class="form-error"><?= e($errorFor('stock_total')) ?></p>
            <?php endif; ?>
        </div>

        <div class="form-field <?= $errorFor('low_stock_threshold') !== '' ? 'form-field--error' : '' ?>">
            <label for="item-threshold-<?= $source !== null ? (int) $source['id'] : 'new' ?>">Low stock at</label>
            <input
                class="input"
                id="item-threshold-<?= $source !== null ? (int) $source['id'] : 'new' ?>"
                name="low_stock_threshold"
                type="number"
                min="0"
                max="1000"
                step="1"
                value="<?= e((string) $value('low_stock_threshold', 5)) ?>"
            >
            <?php if ($errorFor('low_stock_threshold') !== ''): ?>
                <p class="form-error"><?= e($errorFor('low_stock_threshold')) ?></p>
            <?php endif; ?>
        </div>
    </div>

    <div class="form-field <?= $errorFor('description') !== '' ? 'form-field--error' : '' ?>">
        <label for="item-description-<?= $source !== null ? (int) $source['id'] : 'new' ?>">Description <span class="muted">(optional)</span></label>
        <textarea
            class="input"
            id="item-description-<?= $source !== null ? (int) $source['id'] : 'new' ?>"
            name="description"
            rows="2"
            maxlength="2000"
            placeholder="A short description students will see on the menu."
        ><?= e((string) $value('description', '')) ?></textarea>
        <?php if ($errorFor('description') !== ''): ?>
            <p class="form-error"><?= e($errorFor('description')) ?></p>
        <?php endif; ?>
    </div>

    <div class="admin-form-row">
        <div class="form-field <?= $errorFor('image') !== '' ? 'form-field--error' : '' ?>">
            <label for="item-image-<?= $source !== null ? (int) $source['id'] : 'new' ?>">Food photo <span class="muted">(optional)</span></label>
            <input
                class="input input--file"
                id="item-image-<?= $source !== null ? (int) $source['id'] : 'new' ?>"
                name="image"
                type="file"
                accept="image/jpeg,image/png,image/webp,image/gif"
            >
            <?php if ($errorFor('image') !== ''): ?>
                <p class="form-error"><?= e($errorFor('image')) ?></p>
            <?php endif; ?>
        </div>

        <label class="switch-field switch-field--card" for="item-active-<?= $source !== null ? (int) $source['id'] : 'new' ?>">
            <input
                id="item-active-<?= $source !== null ? (int) $source['id'] : 'new' ?>"
                name="is_active"
                type="checkbox"
                value="1"
                <?= $checked($localActive) ?>
            >
            <span>
                <strong>Available on the menu</strong>
                <small>Uncheck to hide the item without deleting its order history.</small>
            </span>
        </label>
    </div>
    <?php
};
?>
<div class="container admin-shell">
    <header class="page-head admin-head">
        <div>
            <p class="eyebrow"><span class="eyebrow__dot" aria-hidden="true"></span> Menu management</p>
            <h1>Menu items</h1>
            <p class="page-head__lede">
                Publish dishes, set today&rsquo;s stock and organise the categories students browse.
                Stock and the sold-out count now live on this screen.
            </p>
        </div>
    </header>

    <dl class="admin-stats" aria-label="Menu summary">
        <div class="admin-stat">
            <dt>Active items</dt>
            <dd><?= e((string) $stats['active']) ?></dd>
        </div>
        <div class="admin-stat">
            <dt>Archived</dt>
            <dd><?= e((string) $stats['archived']) ?></dd>
        </div>
        <div class="admin-stat admin-stat--warning">
            <dt>Low stock today</dt>
            <dd><?= e((string) $stats['low']) ?></dd>
        </div>
        <div class="admin-stat admin-stat--danger">
            <dt>Sold out today</dt>
            <dd><?= e((string) $stats['sold_out']) ?></dd>
        </div>
    </dl>

    <?php if (!$isEdit): ?>
        <section class="panel admin-drawer" id="item-form" data-create-form="item-form" <?= $keepFormOpen ? '' : 'hidden' ?>>
            <div class="panel__head">
                <div>
                    <p class="panel__eyebrow">New item</p>
                    <h2>Add a menu item</h2>
                </div>
                <button type="button" class="btn btn--ghost btn--sm" data-create-close aria-label="Close add item form">&times;</button>
            </div>

            <div class="admin-drawer__body">
                <?php if (!empty($errors['form'])): ?>
                    <div class="alert alert--error" role="alert"><?= e($errors['form']) ?></div>
                <?php endif; ?>

                <form class="form" method="post" action="<?= e(url('admin/menu')) ?>" enctype="multipart/form-data">
                    <?= Sanitizer::csrfField() ?>
                    <?php $renderFields(null); ?>
                    <div class="form-actions">
                        <button class="btn btn--primary" type="submit">Add item to menu</button>
                    </div>
                </form>
            </div>
        </section>
    <?php endif; ?>

    <section class="panel" aria-labelledby="catalogue-heading">
        <div class="panel__head">
            <div>
                <p class="panel__eyebrow">Catalogue</p>
                <h2 id="catalogue-heading">All menu items</h2>
            </div>
            <div class="panel__head-actions">
                <span class="badge badge--neutral"><?= e((string) $stats['total']) ?> total</span>
                <?php if (!$isEdit): ?>
                    <button
                        type="button"
                        class="btn btn--primary btn--sm admin-add-btn"
                        data-create-toggle="item-form"
                        aria-controls="item-form"
                        aria-expanded="<?= $keepFormOpen ? 'true' : 'false' ?>"
                        aria-label="Add a menu item"
                        title="Add a menu item"
                    >+</button>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($items === []): ?>
            <div class="admin-empty">
                <p>The menu is empty. Use the + button above to add your first item.</p>
            </div>
        <?php else: ?>
            <form method="post" action="<?= e(url('admin/menu/stock')) ?>" class="stock-form">
                <?= Sanitizer::csrfField() ?>
                <div class="table-wrap">
                    <table class="route-table admin-table">
                        <thead>
                            <tr>
                                <th scope="col">Item</th>
                                <th scope="col">Category</th>
                                <th scope="col">Price</th>
                                <th scope="col">Stock</th>
                                <th scope="col">Low stock at</th>
                                <th scope="col">Availability</th>
                                <th scope="col"><span class="sr-only">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($items as $item): ?>
                                <?php
                                [$stockClass, $stockText] = match ($item['stock_state']) {
                                    MenuItem::STOCK_AVAILABLE => ['badge--success', $item['stock_remaining'] . ' left'],
                                    MenuItem::STOCK_LOW => ['badge--warning', 'Low: ' . $item['stock_remaining'] . ' left'],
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
                                                <small><?= e((string) $item['slug']) ?></small>
                                            </span>
                                        </div>
                                    </td>
                                    <td><?= e((string) ($item['category_name'] ?? 'Uncategorised')) ?></td>
                                    <td><strong><?= e(money($item['price'])) ?></strong></td>
                                    <td class="admin-stock-cell">
                                        <label class="sr-only" for="stock-<?= e((string) $item['id']) ?>">Stock limit for <?= e((string) $item['name']) ?></label>
                                        <input
                                            class="input input--number"
                                            id="stock-<?= e((string) $item['id']) ?>"
                                            name="stocks[<?= e((string) $item['id']) ?>]"
                                            type="number"
                                            min="0"
                                            max="100000"
                                            step="1"
                                            value="<?= e((string) $item['stock_total']) ?>"
                                            placeholder="Limit"
                                        >
                                    </td>
                                    <td class="admin-stock-cell">
                                        <label class="sr-only" for="threshold-<?= e((string) $item['id']) ?>">Low stock at for <?= e((string) $item['name']) ?></label>
                                        <input
                                            class="input input--number inventory-threshold"
                                            id="threshold-<?= e((string) $item['id']) ?>"
                                            name="thresholds[<?= e((string) $item['id']) ?>]"
                                            type="number"
                                            min="0"
                                            max="1000"
                                            step="1"
                                            value="<?= e((string) $item['low_stock_threshold']) ?>"
                                            placeholder="Low at"
                                        >
                                    </td>
                                    <td>
                                        <div class="admin-availability">
                                            <span class="badge <?= e($stockClass) ?>"><?= e($stockText) ?></span>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="table-actions">
                                            <button
                                                type="button"
                                                class="btn btn--ghost btn--sm"
                                                data-edit-toggle="<?= e((string) $item['id']) ?>"
                                                aria-expanded="<?= $isEdit && (int) $editingItem['id'] === (int) $item['id'] ? 'true' : 'false' ?>"
                                            >
                                                Edit
                                            </button>

                                            <form
                                                method="post"
                                                action="<?= e(url('admin/menu/' . $item['id'] . '/toggle')) ?>"
                                                <?= $item['is_active'] ? 'onsubmit="return confirm(\'Archive this menu item? It will be hidden from the customer menu.\');"' : '' ?>
                                            >
                                                <?= Sanitizer::csrfField() ?>
                                                <button class="btn btn--ghost btn--sm" type="submit">
                                                    <?= $item['is_active'] ? 'Archive' : 'Restore' ?>
                                                </button>
                                            </form>

                                            <form
                                                method="post"
                                                action="<?= e(url('admin/menu/' . $item['id'] . '/delete')) ?>"
                                                onsubmit="return confirm('Delete this menu item? Past orders keep their receipt snapshot.');"
                                            >
                                                <?= Sanitizer::csrfField() ?>
                                                <button class="btn btn--danger btn--sm" type="submit">Delete</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="inventory-actions">
                    <p class="form-hint">Enter <strong>0</strong> to mark an item as sold out.</p>
                    <button class="btn btn--primary" type="submit">Save stock</button>
                </div>
            </form>

            <div class="admin-edit-panels">
                <?php foreach ($items as $item): ?>
                    <?php $panelOpen = $isEdit && (int) $editingItem['id'] === (int) $item['id']; ?>
                    <section
                        class="admin-edit-panel"
                        id="edit-panel-<?= e((string) $item['id']) ?>"
                        data-edit-panel="<?= e((string) $item['id']) ?>"
                        <?= $panelOpen ? '' : 'hidden' ?>
                        aria-label="Edit <?= e((string) $item['name']) ?>"
                    >
                        <div class="panel__head">
                            <div>
                                <p class="panel__eyebrow">Edit item</p>
                                <h3><?= e((string) $item['name']) ?></h3>
                            </div>
                            <button type="button" class="btn btn--ghost btn--sm" data-edit-close aria-label="Close edit form">&times;</button>
                        </div>

                        <form class="form" method="post" action="<?= e(url('admin/menu/' . $item['id'])) ?>" enctype="multipart/form-data">
                            <?= Sanitizer::csrfField() ?>
                            <?php $renderFields($panelOpen ? $editingItem : $item); ?>
                            <?php if ($panelOpen && $currentImage !== null): ?>
                                <div class="image-preview">
                                    <img src="<?= e($currentImage) ?>" alt="Current image for <?= e((string) $editingItem['name']) ?>">
                                    <label class="checkbox-field">
                                        <input type="checkbox" name="remove_image" value="1">
                                        Remove this image when saving
                                    </label>
                                </div>
                            <?php endif; ?>
                            <div class="form-actions">
                                <button class="btn btn--primary" type="submit">Save changes</button>
                                <a class="btn btn--ghost" href="<?= e(url('admin/menu')) ?>">Discard</a>
                            </div>
                        </form>
                    </section>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <section class="panel category-panel" id="categories" aria-labelledby="categories-heading">
        <div class="panel__head">
            <div>
                <p class="panel__eyebrow"><?= is_array($categoryForm) ? 'Edit category' : 'Taxonomy' ?></p>
                <h2 id="categories-heading">Categories</h2>
            </div>
            <?php if (is_array($categoryForm)): ?>
                <a class="btn btn--ghost btn--sm" href="<?= e(url('admin/menu#categories')) ?>">Cancel</a>
            <?php else: ?>
                <button
                    type="button"
                    class="btn btn--primary btn--sm admin-add-btn"
                    data-create-toggle="category-form"
                    aria-controls="category-form"
                    aria-expanded="<?= $categoryFormOpen ? 'true' : 'false' ?>"
                    aria-label="Add a category"
                    title="Add a category"
                >+</button>
            <?php endif; ?>
        </div>

        <div class="admin-grid">
            <form
                class="form form--compact"
                id="category-form"
                data-create-form="category-form"
                <?= $categoryFormOpen ? '' : 'hidden' ?>
                method="post"
                action="<?= e($categoryAction) ?>"
            >
                <?= Sanitizer::csrfField() ?>

                <div class="form-field">
                    <label for="category-name">Name</label>
                    <input
                        class="input"
                        id="category-name"
                        name="name"
                        type="text"
                        maxlength="80"
                        required
                        value="<?= e((string) ($categoryForm['name'] ?? '')) ?>"
                        placeholder="e.g. Hot meals"
                    >
                </div>

                <div class="form-field">
                    <label for="category-description">Description <span class="muted">(optional)</span></label>
                    <input
                        class="input"
                        id="category-description"
                        name="description"
                        type="text"
                        maxlength="255"
                        value="<?= e((string) ($categoryForm['description'] ?? '')) ?>"
                        placeholder="Shown above the category on the menu."
                    >
                </div>

                <div class="admin-form-row">
                    <label class="switch-field" for="category-active">
                        <input
                            id="category-active"
                            name="is_active"
                            type="checkbox"
                            value="1"
                            <?= $checked(!is_array($categoryForm) || (bool) $categoryForm['is_active']) ?>
                        >
                        <span>
                            <strong>Visible</strong>
                            <small>Hidden categories disappear from the student menu.</small>
                        </span>
                    </label>
                </div>

                <div class="form-actions">
                    <button class="btn btn--primary" type="submit">
                        <?= is_array($categoryForm) ? 'Save category' : 'Create category' ?>
                    </button>
                    <?php if (!is_array($categoryForm)): ?>
                        <button type="button" class="btn btn--ghost" data-create-close>Cancel</button>
                    <?php endif; ?>
                </div>
            </form>

            <div class="category-list-wrap">
                <h3 class="category-list__title">Existing categories</h3>

                <?php if ($categories === []): ?>
                    <p class="muted">No categories yet. Create one to organise the menu.</p>
                <?php else: ?>
                    <ul class="category-list">
                        <?php foreach ($categories as $category): ?>
                            <li class="category-row">
                                <div class="category-row__main">
                                    <strong><?= e((string) $category['name']) ?></strong>
                                    <span class="category-row__meta">
                                        <?= e((string) $category['item_count']) ?> item<?= (int) $category['item_count'] === 1 ? '' : 's' ?>
                                        &middot; <code><?= e((string) $category['slug']) ?></code>
                                    </span>
                                </div>

                                <div class="category-row__actions">
                                    <span class="badge <?= $category['is_active'] ? 'badge--success' : 'badge--neutral' ?>">
                                        <?= $category['is_active'] ? 'Visible' : 'Hidden' ?>
                                    </span>

                                    <a class="btn btn--ghost btn--sm"
                                       href="<?= e(url('admin/menu?edit_category=' . $category['id'] . '#categories')) ?>">
                                        Edit
                                    </a>

                                    <form method="post" action="<?= e(url('admin/categories/' . $category['id'] . '/toggle')) ?>">
                                        <?= Sanitizer::csrfField() ?>
                                        <button class="btn btn--ghost btn--sm" type="submit">
                                            <?= $category['is_active'] ? 'Hide' : 'Show' ?>
                                        </button>
                                    </form>

                                    <form
                                        method="post"
                                        action="<?= e(url('admin/categories/' . $category['id'] . '/delete')) ?>"
                                        onsubmit="return confirm('Delete this category? Its items will become uncategorised.');"
                                    >
                                        <?= Sanitizer::csrfField() ?>
                                        <button class="btn btn--danger btn--sm" type="submit">Delete</button>
                                    </form>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
    </section>
</div>

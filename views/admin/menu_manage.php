<?php
/**
 * Admin menu management: item form, category panel and catalogue table.
 *
 * @var list<array<string, mixed>> $items
 * @var list<array<string, mixed>> $categories
 * @var array{total: int, active: int, archived: int, low: int, sold_out: int, not_stocked: int} $stats
 * @var array{mode: string, item: array<string, mixed>|null, errors: array<string, string>, old: array<string, mixed>} $form
 * @var array<string, mixed>|null $categoryToEdit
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

$keepFormOpen = $isEdit || $errors !== [];
?>
<div class="container admin-shell">
    <header class="page-head admin-head">
        <div>
            <p class="eyebrow"><span class="eyebrow__dot" aria-hidden="true"></span> Admin &middot; menu</p>
            <h1>Menu items</h1>
            <p class="page-head__lede">
                Publish dishes, keep prices current and organise the categories students
                browse. Stock for <?= e(date('j M Y', strtotime($today))) ?> lives on the
                <a href="<?= e(url('admin/inventory?date=' . rawurlencode($today))) ?>">daily inventory</a> screen.
            </p>
        </div>

        <nav class="admin-tabs" aria-label="Admin sections">
            <a class="admin-tab" href="<?= e(url('admin')) ?>">Dashboard</a>
            <a class="admin-tab is-active" href="<?= e(url('admin/menu')) ?>" aria-current="page">Menu Items</a>
            <a class="admin-tab" href="<?= e(url('admin/inventory')) ?>">Daily Inventory</a>
        </nav>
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

    <details class="panel admin-drawer" id="item-form" <?= $keepFormOpen ? 'open' : '' ?>>
        <summary class="admin-drawer__summary">
            <span>
                <span class="panel__eyebrow"><?= $isEdit ? 'Editing item' : 'New item' ?></span>
                <strong><?= $isEdit ? 'Update “' . e((string) $editingItem['name']) . '”' : 'Add a menu item' ?></strong>
            </span>
            <span class="admin-drawer__toggle" aria-hidden="true"><?= $isEdit ? 'Close' : 'Open form' ?></span>
        </summary>

        <div class="admin-drawer__body">
            <?php if (!empty($errors['form'])): ?>
                <div class="alert alert--error" role="alert"><?= e($errors['form']) ?></div>
            <?php endif; ?>

            <form class="form" method="post" action="<?= e($formAction) ?>" enctype="multipart/form-data">
                <?= Sanitizer::csrfField() ?>

                <div class="admin-form-row">
                    <div class="form-field <?= $errorFor('name') !== '' ? 'form-field--error' : '' ?>">
                        <label for="item-name">Item name</label>
                        <input
                            class="input"
                            id="item-name"
                            name="name"
                            type="text"
                            maxlength="150"
                            required
                            value="<?= e((string) $field('name', '')) ?>"
                            placeholder="e.g. Jollof rice with chicken"
                        >
                        <?php if ($errorFor('name') !== ''): ?>
                            <p class="form-error"><?= e($errorFor('name')) ?></p>
                        <?php endif; ?>
                    </div>

                    <div class="form-field <?= $errorFor('category_id') !== '' ? 'form-field--error' : '' ?>">
                        <label for="item-category">Category</label>
                        <select class="input" id="item-category" name="category_id">
                            <option value="">Uncategorised</option>
                            <?php $selectedCategoryId = $field('category_id', null); ?>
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
                        <label for="item-price">Price (<?= e((string) config('app.canteen.currency', 'PHP')) ?>)</label>
                        <input
                            class="input"
                            id="item-price"
                            name="price"
                            type="number"
                            min="0"
                            max="9999999.99"
                            step="0.01"
                            inputmode="decimal"
                            required
                            value="<?= e($priceValue) ?>"
                            placeholder="450.00"
                        >
                        <?php if ($errorFor('price') !== ''): ?>
                            <p class="form-error"><?= e($errorFor('price')) ?></p>
                        <?php endif; ?>
                    </div>

                    <div class="form-field">
                        <label for="item-order">Display order</label>
                        <input
                            class="input"
                            id="item-order"
                            name="display_order"
                            type="number"
                            min="0"
                            max="9999"
                            step="1"
                            value="<?= e((string) $field('display_order', 0)) ?>"
                        >
                        <p class="form-hint">Lower numbers appear first within a category.</p>
                    </div>
                </div>

                <div class="form-field <?= $errorFor('description') !== '' ? 'form-field--error' : '' ?>">
                    <label for="item-description">Description <span class="muted">(optional)</span></label>
                    <textarea
                        class="input"
                        id="item-description"
                        name="description"
                        rows="3"
                        maxlength="2000"
                        placeholder="A short description students will see on the menu."
                    ><?= e((string) $field('description', '')) ?></textarea>
                    <?php if ($errorFor('description') !== ''): ?>
                        <p class="form-error"><?= e($errorFor('description')) ?></p>
                    <?php endif; ?>
                </div>

                <div class="admin-form-row">
                    <div class="form-field <?= $errorFor('image') !== '' ? 'form-field--error' : '' ?>">
                        <label for="item-image">Food photo <span class="muted">(optional)</span></label>
                        <input
                            class="input input--file"
                            id="item-image"
                            name="image"
                            type="file"
                            accept="image/jpeg,image/png,image/webp,image/gif"
                        >
                        <p class="form-hint">
                            JPG, PNG, WebP or GIF, up to
                            <?= e(number_format(((int) config('app.uploads.max_size', 2097152)) / 1048576, 1)) ?> MB.
                        </p>
                        <?php if ($errorFor('image') !== ''): ?>
                            <p class="form-error"><?= e($errorFor('image')) ?></p>
                        <?php endif; ?>
                    </div>

                    <label class="switch-field switch-field--card" for="item-active">
                        <input
                            id="item-active"
                            name="is_active"
                            type="checkbox"
                            value="1"
                            <?= $checked($isActive) ?>
                        >
                        <span>
                            <strong>Available on the menu</strong>
                            <small>Uncheck to hide the item without deleting its order history.</small>
                        </span>
                    </label>
                </div>

                <?php if ($currentImage !== null): ?>
                    <div class="image-preview">
                        <img src="<?= e($currentImage) ?>" alt="Current image for <?= e((string) $editingItem['name']) ?>">
                        <label class="checkbox-field">
                            <input type="checkbox" name="remove_image" value="1">
                            Remove this image when saving
                        </label>
                    </div>
                <?php endif; ?>

                <div class="form-actions">
                    <button class="btn btn--primary" type="submit">
                        <?= $isEdit ? 'Save changes' : 'Add item to menu' ?>
                    </button>
                    <?php if ($isEdit): ?>
                        <a class="btn btn--ghost" href="<?= e(url('admin/menu')) ?>">Discard</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </details>

    <section class="panel" aria-labelledby="catalogue-heading">
        <div class="panel__head">
            <div>
                <p class="panel__eyebrow">Catalogue</p>
                <h2 id="catalogue-heading">All menu items</h2>
            </div>
            <span class="badge badge--neutral"><?= e((string) $stats['total']) ?> total</span>
        </div>

        <?php if ($items === []): ?>
            <div class="admin-empty">
                <p>The menu is empty. Add your first item using the form above.</p>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="route-table admin-table">
                    <thead>
                        <tr>
                            <th scope="col">Item</th>
                            <th scope="col">Category</th>
                            <th scope="col">Price</th>
                            <th scope="col">Availability</th>
                            <th scope="col"><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($items as $item): ?>
                            <?php
                            [$stockClass, $stockText] = match ($item['stock_state']) {
                                MenuItem::STOCK_AVAILABLE => [
                                    'badge--success',
                                    $item['stock_remaining'] . ' left',
                                ],
                                MenuItem::STOCK_LOW => [
                                    'badge--warning',
                                    'Low: ' . $item['stock_remaining'] . ' left',
                                ],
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
                                <td>
                                    <div class="admin-availability">
                                        <span class="badge <?= $item['is_active'] ? 'badge--success' : 'badge--neutral' ?>">
                                            <?= $item['is_active'] ? 'Live' : 'Archived' ?>
                                        </span>
                                        <span class="badge <?= e($stockClass) ?>"><?= e($stockText) ?></span>
                                    </div>
                                </td>
                                <td>
                                    <div class="table-actions">
                                        <a class="btn btn--ghost btn--sm"
                                           href="<?= e(url('admin/menu/' . $item['id'] . '/edit')) ?>">
                                            Edit
                                        </a>

                                        <form method="post" action="<?= e(url('admin/menu/' . $item['id'] . '/toggle')) ?>">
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
        <?php endif; ?>
    </section>

    <section class="panel category-panel" id="categories" aria-labelledby="categories-heading">
        <div class="panel__head">
            <div>
                <p class="panel__eyebrow">Taxonomy</p>
                <h2 id="categories-heading"><?= is_array($categoryForm) ? 'Edit category' : 'Add a category' ?></h2>
            </div>
            <?php if (is_array($categoryForm)): ?>
                <a class="btn btn--ghost btn--sm" href="<?= e(url('admin/menu#categories')) ?>">Cancel</a>
            <?php endif; ?>
        </div>

        <div class="admin-grid">
            <form class="form form--compact" method="post" action="<?= e($categoryAction) ?>">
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
                    <div class="form-field">
                        <label for="category-order">Order</label>
                        <input
                            class="input"
                            id="category-order"
                            name="display_order"
                            type="number"
                            min="0"
                            max="9999"
                            step="1"
                            value="<?= e((string) ($categoryForm['display_order'] ?? 0)) ?>"
                        >
                    </div>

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

                <button class="btn btn--primary btn--block" type="submit">
                    <?= is_array($categoryForm) ? 'Save category' : 'Create category' ?>
                </button>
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

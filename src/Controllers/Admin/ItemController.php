<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Helpers\Flash;
use App\Helpers\HttpException;
use App\Helpers\Logger;
use App\Helpers\Request;
use App\Helpers\Response;
use App\Helpers\Sanitizer;
use App\Helpers\View;
use App\Models\Category;
use App\Models\MenuItem;
use InvalidArgumentException;
use Throwable;

/**
 * Admin menu-item management.
 *
 * Handles the catalogue table, the create/edit form and image uploads. Every
 * mutation is CSRF-protected and every SQL statement lives in MenuItem. Only
 * the uploaded file itself is handled here because it is an HTTP concern.
 */
final class ItemController
{
    private MenuItem $items;
    private Category $categories;

    public function __construct(?MenuItem $items = null, ?Category $categories = null)
    {
        $this->items = $items ?? new MenuItem();
        $this->categories = $categories ?? new Category();
    }

    /** Show the catalogue plus the empty create form. */
    public function index(Request $request): Response
    {
        return $this->renderIndex($request, $this->blankForm());
    }

    /** Show the catalogue with the create form focused (same page). */
    public function create(Request $request): Response
    {
        $form = $this->blankForm();
        $form['open'] = true;

        return $this->renderIndex($request, $form);
    }

    /** Show the catalogue with an existing item loaded into the form. */
    public function edit(Request $request): Response
    {
        $item = $this->findOrFail($this->routeId($request));

        return $this->renderIndex($request, [
            'mode' => 'edit',
            'item' => $item,
            'errors' => [],
            'old' => [],
        ]);
    }

    /** Validate and persist a new item, then return to the catalogue. */
    public function store(Request $request): Response
    {
        $this->verifyCsrf($request);

        [$data, $errors] = $this->validate($request);

        if ($errors !== []) {
            return $this->renderIndex($request, [
                'mode' => 'create',
                'item' => null,
                'errors' => $errors,
                'old' => $data,
                'open' => true,
            ], 422);
        }

        $upload = $this->storeImage($request->file('image'));

        if ($upload['error'] !== null) {
            return $this->renderIndex($request, [
                'mode' => 'create',
                'item' => null,
                'errors' => ['image' => $upload['error']],
                'old' => $data,
                'open' => true,
            ], 422);
        }

        $data['image_path'] = $upload['path'];

        try {
            $created = $this->items->create($data);
        } catch (InvalidArgumentException $exception) {
            $this->deleteImage($upload['path']);

            return $this->renderIndex($request, [
                'mode' => 'create',
                'item' => null,
                'errors' => ['form' => $exception->getMessage()],
                'old' => $data,
                'open' => true,
            ], 422);
        } catch (Throwable $exception) {
            $this->deleteImage($upload['path']);
            Logger::exception($exception, 'Menu item creation failed');

            return $this->renderIndex($request, [
                'mode' => 'create',
                'item' => null,
                'errors' => ['form' => 'The item could not be saved right now. Please try again.'],
                'old' => $data,
                'open' => true,
            ], 500);
        }

        Flash::success('“' . $created['name'] . '” was added to the menu.');

        return Response::redirect('/admin/menu');
    }

    /** Validate and update an existing item. */
    public function update(Request $request): Response
    {
        $this->verifyCsrf($request);

        $item = $this->findOrFail($this->routeId($request));
        [$data, $errors] = $this->validate($request);

        if ($errors !== []) {
            return $this->renderIndex($request, [
                'mode' => 'edit',
                'item' => $item,
                'errors' => $errors,
                'old' => $data,
            ], 422);
        }

        $upload = $this->storeImage($request->file('image'));

        if ($upload['error'] !== null) {
            return $this->renderIndex($request, [
                'mode' => 'edit',
                'item' => $item,
                'errors' => ['image' => $upload['error']],
                'old' => $data,
            ], 422);
        }

        $previousImage = $item['image_path'];
        $removeImage = Sanitizer::bool($request->input('remove_image', false));

        if ($upload['path'] !== null) {
            $data['image_path'] = $upload['path'];
        } elseif ($removeImage) {
            $data['image_path'] = null;
        } else {
            $data['image_path'] = $previousImage;
        }

        try {
            $updated = $this->items->update((int) $item['id'], $data);
        } catch (InvalidArgumentException $exception) {
            $this->deleteImage($upload['path']);

            return $this->renderIndex($request, [
                'mode' => 'edit',
                'item' => $item,
                'errors' => ['form' => $exception->getMessage()],
                'old' => $data,
            ], 422);
        } catch (Throwable $exception) {
            $this->deleteImage($upload['path']);
            Logger::exception($exception, 'Menu item update failed');

            return $this->renderIndex($request, [
                'mode' => 'edit',
                'item' => $item,
                'errors' => ['form' => 'The item could not be saved right now. Please try again.'],
                'old' => $data,
            ], 500);
        }

        if (!$updated) {
            $this->deleteImage($upload['path']);
            throw HttpException::notFound('That menu item could not be found.');
        }

        // Only remove the old file after the row has been saved successfully.
        if ($previousImage !== null && $previousImage !== $data['image_path']) {
            $this->deleteImage($previousImage);
        }

        Flash::success('“' . $data['name'] . '” was updated.');

        return Response::redirect('/admin/menu');
    }

    /** Permanently delete an item (historical order lines are preserved). */
    public function destroy(Request $request): Response
    {
        $this->verifyCsrf($request);

        $item = $this->findOrFail($this->routeId($request));

        if (!$this->items->delete((int) $item['id'])) {
            throw HttpException::notFound('That menu item could not be found.');
        }

        $this->deleteImage($item['image_path']);
        Flash::success('“' . $item['name'] . '” was removed from the menu.');

        return Response::redirect('/admin/menu');
    }

    /** Archive or restore an item without deleting its history. */
    public function toggle(Request $request): Response
    {
        $this->verifyCsrf($request);

        $item = $this->findOrFail($this->routeId($request));

        if (!$this->items->toggleActive((int) $item['id'])) {
            throw HttpException::notFound('That menu item could not be found.');
        }

        Flash::success(
            $item['is_active']
                ? '“' . $item['name'] . '” was archived.'
                : '“' . $item['name'] . '” is live on the menu again.'
        );

        return Response::redirect('/admin/menu');
    }

    /** Save stock limits entered directly in the Menu items table. */
    public function updateStock(Request $request): Response
    {
        $this->verifyCsrf($request);

        $rawStocks = $request->input('stocks', []);
        $rawThresholds = $request->input('thresholds', []);

        if (!is_array($rawStocks) || !is_array($rawThresholds)) {
            Flash::error('The stock form was malformed. Please try again.');

            return Response::redirect('/admin/menu');
        }

        $validIds = [];
        foreach ($this->items->allForAdmin(null, true) as $item) {
            $validIds[(int) $item['id']] = true;
        }

        $totals = [];
        $thresholds = [];

        foreach ($rawStocks as $rawId => $rawTotal) {
            $id = Sanitizer::int($rawId, 1);

            if ($id === null || !isset($validIds[$id]) || $rawTotal === '' || $rawTotal === null) {
                continue;
            }

            $total = Sanitizer::int($rawTotal, 0, 100000);

            if ($total === null) {
                Flash::error('Stock limits must be whole numbers from 0 to 100,000.');

                return Response::redirect('/admin/menu');
            }

            $totals[$id] = $total;

            $rawThreshold = $rawThresholds[$id] ?? null;

            if ($rawThreshold !== null && $rawThreshold !== '') {
                $threshold = Sanitizer::int($rawThreshold, 0, 1000);

                if ($threshold === null) {
                    Flash::error('Low-stock values must be whole numbers from 0 to 1,000.');

                    return Response::redirect('/admin/menu');
                }

                $thresholds[$id] = $threshold;
            }
        }

        if ($totals === []) {
            Flash::warning('No stock values were submitted, so nothing changed.');

            return Response::redirect('/admin/menu');
        }

        $written = $this->items->bulkSetStock($totals, $thresholds);
        Flash::success($written . ' stock ' . ($written === 1 ? 'limit was' : 'limits were') . ' updated.');

        return Response::redirect('/admin/menu');
    }

    /**
     * Render the shared admin menu page.
     *
     * @param array{mode: string, item: array<string, mixed>|null, errors: array<string, string>, old: array<string, mixed>} $form
     */
    private function renderIndex(Request $request, array $form, int $status = 200): Response
    {
        $today = date('Y-m-d');
        $items = $this->items->allForAdmin($today);
        $categories = $this->categories->withItemCounts();

        $stats = [
            'total' => count($items),
            'active' => 0,
            'archived' => 0,
            'low' => 0,
            'sold_out' => 0,
            'not_stocked' => 0,
        ];

        foreach ($items as $item) {
            if (!$item['is_active']) {
                $stats['archived']++;
                continue;
            }

            $stats['active']++;

            if ($item['stock_state'] === MenuItem::STOCK_LOW) {
                $stats['low']++;
            } elseif ($item['stock_state'] === MenuItem::STOCK_OUT) {
                $stats['sold_out']++;
            } elseif ($item['stock_state'] === MenuItem::STOCK_UNAVAILABLE) {
                $stats['not_stocked']++;
            }
        }

        $editCategory = null;
        $rawEditCategory = $request->query('edit_category');

        if ($rawEditCategory !== null) {
            $editCategoryId = Sanitizer::int($rawEditCategory, 1);

            if ($editCategoryId !== null) {
                $editCategory = $this->categories->find($editCategoryId);
            }
        }

        return View::page('admin.menu_manage', [
            'items' => $items,
            'categories' => $categories,
            'stats' => $stats,
            'form' => $form,
            'categoryToEdit' => $editCategory,
            'showCategoryForm' => Sanitizer::bool($request->query('create_category', '0')),
            'today' => $today,
        ], [
            'title' => 'Menu management',
            'body_class' => 'page-admin',
            'status' => $status,
        ]);
    }

    /**
     * Validate the create/update payload.
     *
     * @return array{0: array<string, mixed>, 1: array<string, string>}
     */
    private function validate(Request $request): array
    {
        $name = Sanitizer::text($request->input('name', ''), 151);
        $description = Sanitizer::text($request->input('description', ''), 2001);
        $price = Sanitizer::text($request->input('price', ''), 20);
        $rawCategory = $request->input('category_id');
        $displayOrder = Sanitizer::int($request->input('display_order', 0), 0, 9999) ?? 0;
        $isActive = Sanitizer::bool($request->input('is_active', false));
        $rawStock = trim((string) $request->input('stock_total', ''));
        $rawThreshold = trim((string) $request->input('low_stock_threshold', ''));
        $stockTotal = $rawStock === '' ? 0 : Sanitizer::int($rawStock, 0, 100000);
        $threshold = $rawThreshold === '' ? 5 : Sanitizer::int($rawThreshold, 0, 1000);

        $categoryId = ($rawCategory === null || $rawCategory === '' || $rawCategory === '0')
            ? null
            : Sanitizer::int($rawCategory, 1);

        $errors = [];

        if (mb_strlen($name) < 2) {
            $errors['name'] = 'Enter a name of at least 2 characters.';
        } elseif (mb_strlen($name) > 150) {
            $errors['name'] = 'Keep the name to 150 characters or fewer.';
        }

        if ($categoryId === null && $rawCategory !== null && $rawCategory !== '' && $rawCategory !== '0') {
            $errors['category_id'] = 'Choose a valid category.';
        } elseif ($categoryId !== null && $this->categories->find($categoryId) === null) {
            $errors['category_id'] = 'That category no longer exists.';
        }

        if ($price === '' || preg_match('/^\d{1,7}(\.\d{1,2})?$/', $price) !== 1) {
            $errors['price'] = 'Enter a price such as 450 or 450.50.';
        } elseif ((float) $price > 9999999.99) {
            $errors['price'] = 'The price must be 9,999,999.99 or less.';
        }

        if (mb_strlen($description) > 2000) {
            $errors['description'] = 'Keep the description to 2,000 characters or fewer.';
        }

        if ($rawStock !== '' && $stockTotal === null) {
            $errors['stock_total'] = 'Enter a stock limit from 0 to 100,000.';
        }

        if ($rawThreshold !== '' && $threshold === null) {
            $errors['low_stock_threshold'] = 'Enter a low-stock value from 0 to 1,000.';
        }

        return [[
            'name' => $name,
            'category_id' => $categoryId,
            'description' => $description,
            'price' => $price,
            'display_order' => $displayOrder,
            'is_active' => $isActive,
            'stock_total' => $stockTotal ?? 0,
            'low_stock_threshold' => $threshold ?? 5,
        ], $errors];
    }

    /**
     * Validate and move an uploaded image into public/assets/uploads/menu_items.
     *
     * The extension comes from the detected MIME type, never from the client's
     * filename. The stored path is relative to the public web root.
     *
     * @param array<string, mixed>|null $file A single $_FILES entry
     * @return array{path: string|null, error: string|null}
     */
    private function storeImage(?array $file): array
    {
        if ($file === null) {
            return ['path' => null, 'error' => null];
        }

        $errorCode = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);

        if ($errorCode === UPLOAD_ERR_NO_FILE) {
            return ['path' => null, 'error' => null];
        }

        if ($errorCode !== UPLOAD_ERR_OK) {
            return ['path' => null, 'error' => $this->uploadErrorMessage($errorCode)];
        }

        $tmpPath = (string) ($file['tmp_name'] ?? '');
        $size = (int) ($file['size'] ?? 0);
        $maxSize = (int) config('app.uploads.max_size', 2 * 1024 * 1024);

        if ($maxSize <= 0) {
            $maxSize = 2 * 1024 * 1024;
        }

        if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
            return ['path' => null, 'error' => 'The image upload could not be verified. Please try again.'];
        }

        if ($size <= 0 || $size > $maxSize) {
            return [
                'path' => null,
                'error' => 'The image must be smaller than ' . number_format($maxSize / 1048576, 1) . ' MB.',
            ];
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($tmpPath);
        $allowed = config('app.uploads.allowed_mimes', []);

        if (!is_string($mime) || !is_array($allowed) || !isset($allowed[$mime])) {
            return ['path' => null, 'error' => 'Use a JPG, PNG, WebP or GIF image.'];
        }

        $dimensions = @getimagesize($tmpPath);

        if ($dimensions === false) {
            return ['path' => null, 'error' => 'That file is not a readable image.'];
        }

        [$width, $height] = $dimensions;

        if ($width < 1 || $height < 1 || $width > 8000 || $height > 8000) {
            return ['path' => null, 'error' => 'Images must be no larger than 8000 × 8000 pixels.'];
        }

        $relativeDirectory = trim((string) config('app.uploads.menu_items_path', 'assets/uploads/menu_items'), '/');
        $directory = public_path($relativeDirectory);

        if (!is_dir($directory)) {
            @mkdir($directory, 0775, true);
        }

        if (!is_dir($directory) || !is_writable($directory)) {
            Logger::error('Menu upload directory is not writable', ['path' => $directory]);

            return ['path' => null, 'error' => 'The server cannot store uploads right now.'];
        }

        $filename = 'menu-' . date('Ymd') . '-' . bin2hex(random_bytes(8)) . '.' . $allowed[$mime];
        $destination = rtrim($directory, '/\\') . DIRECTORY_SEPARATOR . $filename;

        if (!move_uploaded_file($tmpPath, $destination)) {
            Logger::error('Menu image could not be moved', ['destination' => $destination]);

            return ['path' => null, 'error' => 'The image could not be saved. Please try again.'];
        }

        @chmod($destination, 0644);

        return [
            'path' => $relativeDirectory . '/' . $filename,
            'error' => null,
        ];
    }

    /**
     * Delete a managed upload, refusing anything outside the menu upload dir.
     */
    private function deleteImage(?string $path): void
    {
        if ($path === null || preg_match('#^https?://#i', $path) === 1) {
            return;
        }

        $relativeDirectory = trim((string) config('app.uploads.menu_items_path', 'assets/uploads/menu_items'), '/');
        $normalised = ltrim(str_replace('\\', '/', $path), '/');

        if (!str_starts_with($normalised, $relativeDirectory . '/')) {
            return;
        }

        $file = realpath(public_path($normalised));
        $base = realpath(public_path($relativeDirectory));

        if (
            $file === false
            || $base === false
            || !str_starts_with($file, $base . DIRECTORY_SEPARATOR)
            || !is_file($file)
        ) {
            return;
        }

        @unlink($file);
    }

    /** Friendly text for PHP's upload error codes. */
    private function uploadErrorMessage(int $code): string
    {
        return match ($code) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'The image is too large for the server to accept.',
            UPLOAD_ERR_PARTIAL => 'The image was only partially uploaded. Please try again.',
            UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE => 'The server could not write the uploaded file.',
            UPLOAD_ERR_EXTENSION => 'A server extension stopped the upload.',
            default => 'The image upload failed. Please try again.',
        };
    }

    /**
     * Read the {id} route parameter as a positive integer.
     *
     * @throws HttpException when the value is missing or malformed
     */
    private function routeId(Request $request): int
    {
        $id = Sanitizer::int($request->route('id'), 1);

        if ($id === null) {
            throw HttpException::notFound('That menu item could not be found.');
        }

        return $id;
    }

    /** @throws HttpException @return array<string, mixed> */
    private function findOrFail(int $id): array
    {
        $item = $this->items->find($id);

        if ($item === null) {
            throw HttpException::notFound('That menu item could not be found.');
        }

        return $item;
    }

    /** Enforce the per-session CSRF token for every mutation. */
    private function verifyCsrf(Request $request): void
    {
        if (!Sanitizer::verifyRequest($request)) {
            throw new HttpException(419, 'Your session expired before the form was submitted. Please try again.');
        }
    }

    /**
     * @return array{mode: string, item: null, errors: array<string, string>, old: array<string, mixed>}
     */
    private function blankForm(): array
    {
        return [
            'mode' => 'create',
            'item' => null,
            'errors' => [],
            'old' => [],
            'open' => false,
        ];
    }
}

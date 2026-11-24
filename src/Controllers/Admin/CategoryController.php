<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Helpers\Flash;
use App\Helpers\HttpException;
use App\Helpers\Logger;
use App\Helpers\Request;
use App\Helpers\Response;
use App\Helpers\Sanitizer;
use App\Models\Category;
use InvalidArgumentException;
use Throwable;

/**
 * Admin category management.
 *
 * The category list and form live on the shared menu management screen, so
 * these actions validate, mutate and redirect back with a flash message.
 */
final class CategoryController
{
    private Category $categories;

    public function __construct(?Category $categories = null)
    {
        $this->categories = $categories ?? new Category();
    }

    /** Create a category from the inline panel on the menu screen. */
    public function store(Request $request): Response
    {
        $this->verifyCsrf($request);

        [$data, $errors] = $this->validate($request);

        if ($errors !== []) {
            Flash::error(implode(' ', $errors));

            return Response::redirect('/admin/menu?create_category=1#categories');
        }

        if ($this->categories->nameExists($data['name'])) {
            Flash::error('A category called “' . $data['name'] . '” already exists.');

            return Response::redirect('/admin/menu?create_category=1#categories');
        }

        try {
            $created = $this->categories->create($data);
        } catch (InvalidArgumentException $exception) {
            Flash::error($exception->getMessage());

            return Response::redirect('/admin/menu?create_category=1#categories');
        } catch (Throwable $exception) {
            Logger::exception($exception, 'Category creation failed');
            Flash::error('The category could not be saved right now. Please try again.');

            return Response::redirect('/admin/menu?create_category=1#categories');
        }

        Flash::success('Category “' . $created['name'] . '” was created.');

        return Response::redirect('/admin/menu#categories');
    }

    /** Update an existing category. */
    public function update(Request $request): Response
    {
        $this->verifyCsrf($request);

        $category = $this->findOrFail($this->routeId($request));
        [$data, $errors] = $this->validate($request);

        if ($errors !== []) {
            Flash::error(implode(' ', $errors));

            return Response::redirect('/admin/menu?edit_category=' . $category['id'] . '#categories');
        }

        if ($this->categories->nameExists($data['name'], (int) $category['id'])) {
            Flash::error('Another category already uses that name.');

            return Response::redirect('/admin/menu?edit_category=' . $category['id'] . '#categories');
        }

        try {
            $updated = $this->categories->update((int) $category['id'], $data);
        } catch (InvalidArgumentException $exception) {
            Flash::error($exception->getMessage());

            return Response::redirect('/admin/menu?edit_category=' . $category['id'] . '#categories');
        } catch (Throwable $exception) {
            Logger::exception($exception, 'Category update failed');
            Flash::error('The category could not be saved right now. Please try again.');

            return Response::redirect('/admin/menu?edit_category=' . $category['id'] . '#categories');
        }

        if (!$updated) {
            throw HttpException::notFound('That category could not be found.');
        }

        Flash::success('Category “' . $data['name'] . '” was updated.');

        return Response::redirect('/admin/menu#categories');
    }

    /**
     * Delete a category. Its menu items survive and become uncategorised
     * because menu_items.category_id is declared ON DELETE SET NULL.
     */
    public function destroy(Request $request): Response
    {
        $this->verifyCsrf($request);

        $category = $this->findOrFail($this->routeId($request));

        if (!$this->categories->delete((int) $category['id'])) {
            throw HttpException::notFound('That category could not be found.');
        }

        Flash::success('Category “' . $category['name'] . '” was deleted. Its items are now uncategorised.');

        return Response::redirect('/admin/menu#categories');
    }

    /** Show or hide a category without deleting it. */
    public function toggle(Request $request): Response
    {
        $this->verifyCsrf($request);

        $category = $this->findOrFail($this->routeId($request));

        if (!$this->categories->toggleActive((int) $category['id'])) {
            throw HttpException::notFound('That category could not be found.');
        }

        Flash::success(
            $category['is_active']
                ? 'Category “' . $category['name'] . '” was hidden.'
                : 'Category “' . $category['name'] . '” is visible again.'
        );

        return Response::redirect('/admin/menu#categories');
    }

    /**
     * Validate the category form.
     *
     * @return array{0: array<string, mixed>, 1: list<string>}
     */
    private function validate(Request $request): array
    {
        $name = Sanitizer::text($request->input('name', ''), 81);
        $description = Sanitizer::text($request->input('description', ''), 256);
        $displayOrder = Sanitizer::int($request->input('display_order', 0), 0, 9999) ?? 0;
        $isActive = Sanitizer::bool($request->input('is_active', false));

        $errors = [];

        if (mb_strlen($name) < 2) {
            $errors[] = 'Enter a category name of at least 2 characters.';
        } elseif (mb_strlen($name) > 80) {
            $errors[] = 'Keep the category name to 80 characters or fewer.';
        }

        if (mb_strlen($description) > 255) {
            $errors[] = 'Keep the category description to 255 characters or fewer.';
        }

        return [[
            'name' => $name,
            'description' => $description,
            'display_order' => $displayOrder,
            'is_active' => $isActive,
        ], $errors];
    }

    /**
     * Read and validate the {id} route parameter.
     *
     * @throws HttpException
     */
    private function routeId(Request $request): int
    {
        $id = Sanitizer::int($request->route('id'), 1);

        if ($id === null) {
            throw HttpException::notFound('That category could not be found.');
        }

        return $id;
    }

    /**
     * @throws HttpException
     * @return array<string, mixed>
     */
    private function findOrFail(int $id): array
    {
        $category = $this->categories->find($id);

        if ($category === null) {
            throw HttpException::notFound('That category could not be found.');
        }

        return $category;
    }

    /** Enforce the per-session CSRF token for every mutation. */
    private function verifyCsrf(Request $request): void
    {
        if (!Sanitizer::verifyRequest($request)) {
            throw new HttpException(419, 'Your session expired before the form was submitted. Please try again.');
        }
    }
}

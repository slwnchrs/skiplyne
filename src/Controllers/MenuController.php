<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\Request;
use App\Helpers\Response;
use App\Helpers\Sanitizer;
use App\Helpers\View;
use App\Models\Category;
use App\Models\MenuItem;

/**
 * Student / teacher menu browsing.
 *
 * The controller only orchestrates: categories and items come from the
 * models, availability comes from the stock fields on each menu item, and all
 * display decisions live in views/student/menu.php.
 */
final class MenuController
{
    private MenuItem $items;
    private Category $categories;

    public function __construct(?MenuItem $items = null, ?Category $categories = null)
    {
        $this->items = $items ?? new MenuItem();
        $this->categories = $categories ?? new Category();
    }

    /**
     * Render the live catalogue for today, optionally filtered by category and
     * free-text search. Items are grouped by category for easier scanning.
     */
    public function index(Request $request): Response
    {
        $categorySlug = Sanitizer::text($request->query('category', ''), 100);
        $categorySlug = $categorySlug !== '' ? Category::slugify($categorySlug) : null;
        $search = Sanitizer::text($request->query('q', ''), 80);
        $today = date('Y-m-d');

        $categories = $this->categories->withItemCounts(true);
        $items = $this->items->catalog($categorySlug, $search !== '' ? $search : null, $today);

        $grouped = [];
        foreach ($items as $item) {
            $group = (string) ($item['category_name'] ?? 'More from the canteen');
            $grouped[$group][] = $item;
        }

        $stats = [
            'available' => 0,
            'low' => 0,
            'sold_out' => 0,
            'unavailable' => 0,
        ];

        foreach ($items as $item) {
            switch ($item['stock_state']) {
                case MenuItem::STOCK_AVAILABLE:
                    $stats['available']++;
                    break;

                case MenuItem::STOCK_LOW:
                    $stats['available']++;
                    $stats['low']++;
                    break;

                case MenuItem::STOCK_OUT:
                    $stats['sold_out']++;
                    break;

                default:
                    $stats['unavailable']++;
                    break;
            }
        }

        $selectedCategory = null;
        foreach ($categories as $category) {
            if ($categorySlug !== null && $category['slug'] === $categorySlug) {
                $selectedCategory = $category;
                break;
            }
        }

        return View::page('student.menu', [
            'categories' => $categories,
            'items' => $items,
            'grouped' => $grouped,
            'stats' => $stats,
            'filters' => [
                'category' => $categorySlug ?? '',
                'q' => $search,
            ],
            'selectedCategory' => $selectedCategory,
            'today' => $today,
        ], [
            'title' => 'Today’s menu',
            'body_class' => 'page-menu',
        ]);
    }
}

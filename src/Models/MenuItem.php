<?php

declare(strict_types=1);

namespace App\Models;

use App\Helpers\Database;
use App\Helpers\Sanitizer;
use InvalidArgumentException;
use PDO;

/**
 * Menu item persistence and menu catalogue queries.
 *
 * A menu item is a sellable product. Its price is stored on the item, while
 * per-day availability lives in daily_inventory. Catalogue queries therefore
 * LEFT JOIN the inventory row for the requested date and expose a normalised
 * stock state the views can render directly.
 */
final class MenuItem
{
    /** A joined menu item without a stock row for the requested day. */
    public const STOCK_UNAVAILABLE = 'unavailable';
    public const STOCK_OUT = 'out_of_stock';
    public const STOCK_LOW = 'low_stock';
    public const STOCK_AVAILABLE = 'available';

    private ?PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo;
    }

    /**
     * Student-facing catalogue: active items in active categories, filtered by
     * category slug and/or a free-text search, with stock for one day.
     *
     * @return list<array<string, mixed>>
     */
    public function catalog(?string $categorySlug = null, ?string $search = null, ?string $date = null): array
    {
        $date = $date ?? date('Y-m-d');

        $sql = $this->selectWithAvailability()
            . ' WHERE mi.is_active = 1
                  AND (c.id IS NULL OR c.is_active = 1)';

        $parameters = ['inventory_date' => $date];

        if ($categorySlug !== null && $categorySlug !== '') {
            $sql .= ' AND c.slug = :category_slug';
            $parameters['category_slug'] = $categorySlug;
        }

        if ($search !== null && $search !== '') {
            // Native MySQL prepared statements require a distinct placeholder
            // for every occurrence, even when the bound value is identical.
            $sql .= ' AND (mi.name LIKE :search_name OR mi.description LIKE :search_description)';
            $parameters['search_name'] = '%' . $search . '%';
            $parameters['search_description'] = '%' . $search . '%';
        }

        $sql .= $this->catalogueOrder();

        $statement = $this->db()->prepare($sql);
        $statement->execute($parameters);

        return array_map($this->hydrate(...), $statement->fetchAll());
    }

    /**
     * Admin catalogue: every item (active or archived) plus stock for a day.
     *
     * @return list<array<string, mixed>>
     */
    public function allForAdmin(?string $date = null, bool $onlyActive = false): array
    {
        $date = $date ?? date('Y-m-d');

        $sql = $this->selectWithAvailability();

        if ($onlyActive) {
            $sql .= ' WHERE mi.is_active = 1';
        }

        $sql .= $this->catalogueOrder();

        $statement = $this->db()->prepare($sql);
        $statement->execute(['inventory_date' => $date]);

        return array_map($this->hydrate(...), $statement->fetchAll());
    }

    /**
     * Find one item with category and stock context.
     *
     * @return array<string, mixed>|null
     */
    public function find(int $id, ?string $date = null): ?array
    {
        $statement = $this->db()->prepare(
            $this->selectWithAvailability() . ' WHERE mi.id = :id LIMIT 1'
        );
        $statement->execute([
            'inventory_date' => $date ?? date('Y-m-d'),
            'id' => $id,
        ]);

        $row = $statement->fetch();

        return is_array($row) ? $this->hydrate($row) : null;
    }

    /**
     * Persist a new menu item and return the created record.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     *
     * @throws InvalidArgumentException for invalid names, categories or prices
     */
    public function create(array $data): array
    {
        $name = $this->normaliseName($data['name'] ?? '');
        $categoryId = $this->normaliseCategoryId($data['category_id'] ?? null);

        $statement = $this->db()->prepare(
            'INSERT INTO menu_items
                (category_id, name, slug, description, price, image_path, is_active, display_order)
             VALUES
                (:category_id, :name, :slug, :description, :price, :image_path, :is_active, :display_order)'
        );
        $statement->execute([
            'category_id' => $categoryId,
            'name' => $name,
            'slug' => $this->uniqueSlug((string) ($data['slug'] ?? $name)),
            'description' => $this->normaliseDescription($data['description'] ?? null),
            'price' => $this->normalisePrice($data['price'] ?? 0),
            'image_path' => $this->normaliseImagePath($data['image_path'] ?? null),
            'is_active' => Sanitizer::bool($data['is_active'] ?? true) ? 1 : 0,
            'display_order' => max(0, (int) ($data['display_order'] ?? 0)),
        ]);

        $created = $this->find((int) $this->db()->lastInsertId());

        if ($created === null) {
            throw new \RuntimeException('The new menu item could not be reloaded.');
        }

        return $created;
    }

    /**
     * Update an existing menu item. Returns false when the id does not exist.
     *
     * @param array<string, mixed> $data
     *
     * @throws InvalidArgumentException for invalid names, categories or prices
     */
    public function update(int $id, array $data): bool
    {
        $existing = $this->find($id);

        if ($existing === null) {
            return false;
        }

        $name = $this->normaliseName($data['name'] ?? '');
        $slugSource = Sanitizer::text($data['slug'] ?? '', 180);

        $statement = $this->db()->prepare(
            'UPDATE menu_items
             SET category_id = :category_id,
                 name = :name,
                 slug = :slug,
                 description = :description,
                 price = :price,
                 image_path = :image_path,
                 is_active = :is_active,
                 display_order = :display_order
             WHERE id = :id'
        );

        return $statement->execute([
            'category_id' => $this->normaliseCategoryId($data['category_id'] ?? null),
            'name' => $name,
            // Keep the published slug stable when only the display name changes;
            // explicit slug updates still go through uniqueness checks.
            'slug' => $slugSource !== ''
                ? $this->uniqueSlug($slugSource, $id)
                : (string) $existing['slug'],
            'description' => $this->normaliseDescription($data['description'] ?? null),
            'price' => $this->normalisePrice($data['price'] ?? 0),
            'image_path' => $this->normaliseImagePath($data['image_path'] ?? null),
            'is_active' => Sanitizer::bool($data['is_active'] ?? false) ? 1 : 0,
            'display_order' => max(0, (int) ($data['display_order'] ?? 0)),
            'id' => $id,
        ]);
    }

    /**
     * Delete an item. Historical order lines keep their name/price snapshot
     * because order_items.menu_item_id is declared ON DELETE SET NULL.
     */
    public function delete(int $id): bool
    {
        $statement = $this->db()->prepare('DELETE FROM menu_items WHERE id = :id');

        return $statement->execute(['id' => $id]) && $statement->rowCount() > 0;
    }

    /** Flip an item between visible and archived. */
    public function toggleActive(int $id): bool
    {
        $statement = $this->db()->prepare(
            'UPDATE menu_items SET is_active = CASE WHEN is_active = 1 THEN 0 ELSE 1 END WHERE id = :id'
        );

        return $statement->execute(['id' => $id]) && $statement->rowCount() > 0;
    }

    /** Whether a menu slug is already used by another item. */
    public function slugExists(string $slug, ?int $exceptId = null): bool
    {
        $sql = 'SELECT 1 FROM menu_items WHERE slug = :slug';
        $parameters = ['slug' => $slug];

        if ($exceptId !== null) {
            $sql .= ' AND id <> :id';
            $parameters['id'] = $exceptId;
        }

        $statement = $this->db()->prepare($sql . ' LIMIT 1');
        $statement->execute($parameters);

        return $statement->fetchColumn() !== false;
    }

    /** Produce a collision-free slug for a menu item. */
    public function uniqueSlug(string $value, ?int $exceptId = null): string
    {
        $base = Category::slugify($value);
        $slug = $base;
        $suffix = 2;

        while ($this->slugExists($slug, $exceptId)) {
            $slug = $base . '-' . $suffix;
            $suffix++;

            if ($suffix > 100) {
                $slug = $base . '-' . bin2hex(random_bytes(3));
                break;
            }
        }

        return $slug;
    }

    /** Whether a category id exists (used to reject forged form values). */
    public function categoryExists(int $id): bool
    {
        $statement = $this->db()->prepare('SELECT 1 FROM categories WHERE id = :id LIMIT 1');
        $statement->execute(['id' => $id]);

        return $statement->fetchColumn() !== false;
    }

    /**
     * Shared SELECT with category and daily stock context.
     *
     * The :inventory_date placeholder is always supplied by the caller, even
     * when no inventory row exists, because it lives in the LEFT JOIN condition.
     */
    private function selectWithAvailability(): string
    {
        return 'SELECT mi.id, mi.category_id, mi.name, mi.slug, mi.description, mi.price,
                       mi.image_path, mi.is_active, mi.display_order, mi.created_at, mi.updated_at,
                       c.name AS category_name, c.slug AS category_slug,
                       c.display_order AS category_order, c.is_active AS category_active,
                       di.stock_total, di.stock_remaining, di.low_stock_threshold
                FROM menu_items mi
                LEFT JOIN categories c ON c.id = mi.category_id
                LEFT JOIN daily_inventory di
                       ON di.menu_item_id = mi.id AND di.inventory_date = :inventory_date';
    }

    /** Deterministic catalogue ordering with uncategorised items last. */
    private function catalogueOrder(): string
    {
        return ' ORDER BY CASE WHEN c.id IS NULL THEN 1 ELSE 0 END ASC,
                          c.display_order ASC, c.name ASC,
                          mi.display_order ASC, mi.name ASC';
    }

    /** @throws InvalidArgumentException */
    private function normaliseName(mixed $name): string
    {
        $name = Sanitizer::text($name, 150);

        if ($name === '' || mb_strlen($name) < 2) {
            throw new InvalidArgumentException('A menu item name of at least 2 characters is required.');
        }

        return $name;
    }

    /** @throws InvalidArgumentException when a non-null category does not exist */
    private function normaliseCategoryId(mixed $categoryId): ?int
    {
        if ($categoryId === null || $categoryId === '' || $categoryId === '0') {
            return null;
        }

        $id = Sanitizer::int($categoryId, 1);

        if ($id === null || !$this->categoryExists($id)) {
            throw new InvalidArgumentException('The selected category does not exist.');
        }

        return $id;
    }

    /** @throws InvalidArgumentException */
    private function normalisePrice(mixed $price): float
    {
        if (!is_numeric($price)) {
            throw new InvalidArgumentException('Enter a valid price.');
        }

        $value = (float) $price;

        if ($value < 0 || $value > 9999999.99) {
            throw new InvalidArgumentException('The price must be between 0.00 and 9,999,999.99.');
        }

        return round($value, 2);
    }

    /** Trim and length-limit the optional description. */
    private function normaliseDescription(mixed $description): ?string
    {
        $text = Sanitizer::text($description, 2000);

        return $text !== '' ? $text : null;
    }

    /** Keep only a relative or remote image path; null means "no image". */
    private function normaliseImagePath(mixed $path): ?string
    {
        $text = Sanitizer::text($path, 255);

        return $text !== '' ? $text : null;
    }

    /**
     * Cast database scalars, then derive display-friendly stock fields.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function hydrate(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['category_id'] = $row['category_id'] === null ? null : (int) $row['category_id'];
        $row['price'] = (float) $row['price'];
        $row['is_active'] = (int) $row['is_active'] === 1;
        $row['display_order'] = (int) $row['display_order'];
        $row['category_active'] = isset($row['category_active'])
            ? (int) $row['category_active'] === 1
            : null;
        $row['category_order'] = isset($row['category_order']) ? (int) $row['category_order'] : null;

        $threshold = $row['low_stock_threshold'] ?? null;
        $remaining = $row['stock_remaining'] ?? null;

        $row['stock_total'] = $row['stock_total'] === null ? null : (int) $row['stock_total'];
        $row['stock_remaining'] = $remaining === null ? null : (int) $remaining;
        $row['low_stock_threshold'] = $threshold === null ? 5 : (int) $threshold;

        if ($row['stock_remaining'] === null) {
            $row['stock_state'] = self::STOCK_UNAVAILABLE;
        } elseif ($row['stock_remaining'] === 0) {
            $row['stock_state'] = self::STOCK_OUT;
        } elseif ($row['stock_remaining'] <= $row['low_stock_threshold']) {
            $row['stock_state'] = self::STOCK_LOW;
        } else {
            $row['stock_state'] = self::STOCK_AVAILABLE;
        }

        $row['is_available'] = $row['stock_remaining'] !== null && $row['stock_remaining'] > 0;

        return $row;
    }

    /** Lazily resolve the shared PDO connection. */
    private function db(): PDO
    {
        return $this->pdo ??= Database::connection();
    }
}

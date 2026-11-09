<?php

declare(strict_types=1);

namespace App\Models;

use App\Helpers\Database;
use App\Helpers\Sanitizer;
use InvalidArgumentException;
use PDO;

/**
 * Menu category persistence.
 *
 * Categories are a flat taxonomy (no nesting) used to group the student menu
 * and to power the filter chips. All reads/writes use prepared statements;
 * slugs are generated once and kept stable so bookmarked filters do not break
 * when an admin renames a category.
 */
final class Category
{
    private ?PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo;
    }

    /**
     * Return every category, optionally limited to active ones.
     *
     * @return list<array<string, mixed>>
     */
    public function all(bool $onlyActive = false): array
    {
        $sql = 'SELECT id, name, slug, description, display_order, is_active, created_at, updated_at
                FROM categories';

        if ($onlyActive) {
            $sql .= ' WHERE is_active = 1';
        }

        $sql .= ' ORDER BY display_order ASC, name ASC';

        $statement = $this->db()->prepare($sql);
        $statement->execute();

        return array_map($this->hydrate(...), $statement->fetchAll());
    }

    /**
     * List categories with the number of active menu items in each.
     *
     * A LEFT JOIN keeps empty categories visible so an admin can still manage
     * them after their last item has been archived.
     *
     * @return list<array<string, mixed>>
     */
    public function withItemCounts(bool $onlyActive = false): array
    {
        $sql = 'SELECT c.id, c.name, c.slug, c.description, c.display_order, c.is_active,
                       c.created_at, c.updated_at, COUNT(mi.id) AS item_count
                FROM categories c
                LEFT JOIN menu_items mi
                       ON mi.category_id = c.id AND mi.is_active = 1';

        if ($onlyActive) {
            $sql .= ' WHERE c.is_active = 1';
        }

        $sql .= ' GROUP BY c.id, c.name, c.slug, c.description, c.display_order, c.is_active,
                         c.created_at, c.updated_at
                  ORDER BY c.display_order ASC, c.name ASC';

        $statement = $this->db()->prepare($sql);
        $statement->execute();

        return array_map($this->hydrate(...), $statement->fetchAll());
    }

    /**
     * Find a single category by primary key.
     *
     * @return array<string, mixed>|null
     */
    public function find(int $id): ?array
    {
        $statement = $this->db()->prepare(
            'SELECT id, name, slug, description, display_order, is_active, created_at, updated_at
             FROM categories WHERE id = :id LIMIT 1'
        );
        $statement->execute(['id' => $id]);

        $row = $statement->fetch();

        return is_array($row) ? $this->hydrate($row) : null;
    }

    /**
     * Find a category by its URL-safe slug (used by the student filter).
     *
     * @return array<string, mixed>|null
     */
    public function findBySlug(string $slug): ?array
    {
        $statement = $this->db()->prepare(
            'SELECT id, name, slug, description, display_order, is_active, created_at, updated_at
             FROM categories WHERE slug = :slug LIMIT 1'
        );
        $statement->execute(['slug' => self::slugify($slug)]);

        $row = $statement->fetch();

        return is_array($row) ? $this->hydrate($row) : null;
    }

    /**
     * Persist a new category and return the created record.
     *
     * @param array{name?: mixed, slug?: mixed, description?: mixed, display_order?: mixed, is_active?: mixed} $data
     * @return array<string, mixed>
     *
     * @throws InvalidArgumentException when the name is empty
     */
    public function create(array $data): array
    {
        $name = Sanitizer::text($data['name'] ?? '', 80);

        if ($name === '') {
            throw new InvalidArgumentException('A category name is required.');
        }

        $statement = $this->db()->prepare(
            'INSERT INTO categories (name, slug, description, display_order, is_active)
             VALUES (:name, :slug, :description, :display_order, :is_active)'
        );
        $statement->execute([
            'name' => $name,
            'slug' => $this->uniqueSlug((string) ($data['slug'] ?? $name)),
            'description' => $this->normaliseDescription($data['description'] ?? null),
            'display_order' => max(0, (int) ($data['display_order'] ?? 0)),
            'is_active' => Sanitizer::bool($data['is_active'] ?? true) ? 1 : 0,
        ]);

        $created = $this->find((int) $this->db()->lastInsertId());

        if ($created === null) {
            throw new \RuntimeException('The new category could not be reloaded.');
        }

        return $created;
    }

    /**
     * Update an existing category. Returns false when the id does not exist.
     *
     * @param array{name?: mixed, slug?: mixed, description?: mixed, display_order?: mixed, is_active?: mixed} $data
     *
     * @throws InvalidArgumentException when the name is empty
     */
    public function update(int $id, array $data): bool
    {
        $existing = $this->find($id);

        if ($existing === null) {
            return false;
        }

        $name = Sanitizer::text($data['name'] ?? '', 80);

        if ($name === '') {
            throw new InvalidArgumentException('A category name is required.');
        }

        $slugSource = Sanitizer::text($data['slug'] ?? '', 100);

        $statement = $this->db()->prepare(
            'UPDATE categories
             SET name = :name,
                 slug = :slug,
                 description = :description,
                 display_order = :display_order,
                 is_active = :is_active
             WHERE id = :id'
        );

        return $statement->execute([
            'name' => $name,
            // Renaming a category must not break bookmarked filter URLs.
            'slug' => $slugSource !== ''
                ? $this->uniqueSlug($slugSource, $id)
                : (string) $existing['slug'],
            'description' => $this->normaliseDescription($data['description'] ?? null),
            'display_order' => max(0, (int) ($data['display_order'] ?? 0)),
            'is_active' => Sanitizer::bool($data['is_active'] ?? false) ? 1 : 0,
            'id' => $id,
        ]);
    }

    /**
     * Delete a category. Menu items keep existing thanks to ON DELETE SET NULL.
     */
    public function delete(int $id): bool
    {
        $statement = $this->db()->prepare('DELETE FROM categories WHERE id = :id');

        return $statement->execute(['id' => $id]) && $statement->rowCount() > 0;
    }

    /** Flip a category between visible and hidden. */
    public function toggleActive(int $id): bool
    {
        $statement = $this->db()->prepare(
            'UPDATE categories SET is_active = CASE WHEN is_active = 1 THEN 0 ELSE 1 END WHERE id = :id'
        );

        return $statement->execute(['id' => $id]) && $statement->rowCount() > 0;
    }

    /** Whether a category name is already in use (case-insensitive). */
    public function nameExists(string $name, ?int $exceptId = null): bool
    {
        $sql = 'SELECT 1 FROM categories WHERE LOWER(name) = LOWER(:name)';
        $parameters = ['name' => Sanitizer::text($name, 80)];

        if ($exceptId !== null) {
            $sql .= ' AND id <> :id';
            $parameters['id'] = $exceptId;
        }

        $statement = $this->db()->prepare($sql . ' LIMIT 1');
        $statement->execute($parameters);

        return $statement->fetchColumn() !== false;
    }

    /** Whether a slug is already taken by a different category. */
    public function slugExists(string $slug, ?int $exceptId = null): bool
    {
        $sql = 'SELECT 1 FROM categories WHERE slug = :slug';
        $parameters = ['slug' => $slug];

        if ($exceptId !== null) {
            $sql .= ' AND id <> :id';
            $parameters['id'] = $exceptId;
        }

        $statement = $this->db()->prepare($sql . ' LIMIT 1');
        $statement->execute($parameters);

        return $statement->fetchColumn() !== false;
    }

    /**
     * Produce a collision-free slug, appending -2, -3, ... when necessary.
     */
    public function uniqueSlug(string $value, ?int $exceptId = null): string
    {
        $base = self::slugify($value);
        $slug = $base;
        $suffix = 2;

        while ($this->slugExists($slug, $exceptId)) {
            $slug = $base . '-' . $suffix;
            $suffix++;

            if ($suffix > 100) {
                // Extremely unlikely; guarantees termination without a loop.
                $slug = $base . '-' . bin2hex(random_bytes(3));
                break;
            }
        }

        return $slug;
    }

    /** Convert arbitrary text into a lowercase, ASCII, hyphenated slug. */
    public static function slugify(string $value): string
    {
        $value = mb_strtolower(trim($value));
        $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);

        if (is_string($ascii) && $ascii !== '') {
            $value = $ascii;
        }

        $value = preg_replace('/[^a-z0-9]+/', '-', $value) ?? '';
        $value = trim($value, '-');

        return $value !== '' ? mb_substr($value, 0, 100) : 'category';
    }

    /** Trim and length-limit the optional description. */
    private function normaliseDescription(mixed $description): ?string
    {
        $text = Sanitizer::text($description, 255);

        return $text !== '' ? $text : null;
    }

    /**
     * Cast database scalars to PHP types and decode booleans.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function hydrate(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['display_order'] = (int) $row['display_order'];
        $row['is_active'] = (int) $row['is_active'] === 1;

        if (array_key_exists('item_count', $row)) {
            $row['item_count'] = (int) $row['item_count'];
        }

        return $row;
    }

    /** Lazily resolve the shared PDO connection. */
    private function db(): PDO
    {
        return $this->pdo ??= Database::connection();
    }
}

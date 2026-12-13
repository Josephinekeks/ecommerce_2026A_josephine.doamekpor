<?php
/*
 * AI Contribution: 40%
 * Independent Contribution: 60%
 *
 * AI-assisted sections:
 * - Database queries and the rules for stock, orders, returns, dashboard and skin quiz.
 *
 * Independently developed:
 * - Built on the weekly lab outline code and refactored into this MVC structure.
 * - Business rules and skin quiz rules agreed with the owner.
 * - Changes needed for the school server database (no views), product data and testing.
 */
/*
 * CategoryBrand.php: the owner's tools for managing categories and brands.
 *
 * Rules I follow for both:
 * - A name is trimmed, spaces are collapsed, and it must be 2 to 60 characters. Spaces alone are refused.
 * - Two categories (or two brands) cannot have the same name. The database compares names without caring about capitals.
 * - The slug (the name in the address, for example shop?category=serums) is made once, when the item is created.
 *   Renaming does not change it, so old links and the skin quiz (which looks categories up by slug) keep working.
 * - Something can only be removed when no product uses it, so no product is ever left without a category or brand.
 * Every query uses placeholders (:name), so typed text can never change the SQL.
 */
declare(strict_types=1);

final class CategoryAdmin
{
    public const NAME_MAX = 60;                              // the longest name I accept
    public const NAME_PATTERN = "/^[\\p{L}\\p{N} &'’().,+\\/-]+$/u"; // letters (any language), numbers, spaces and & ' ( ) . , + / -
    public const SORT_MAX = 999;                             // sort order runs from 0 to 999; smaller numbers show first

    /** Every category with its parent's name, how many products use it and how many sub-categories it has. */
    public static function all(): array
    {
        return Database::all(
            'SELECT c.id, c.parent_id, c.name, c.slug, c.sort_order, parent.name AS parent_name,
                    (SELECT COUNT(*) FROM products p WHERE p.category_id = c.id) AS product_count,
                    (SELECT COUNT(*) FROM categories k WHERE k.parent_id = c.id) AS child_count
               FROM categories c
          LEFT JOIN categories parent ON parent.id = c.parent_id
           ORDER BY COALESCE(parent.sort_order, c.sort_order), COALESCE(parent.name, c.name), c.parent_id IS NOT NULL, c.sort_order, c.name'
        );                                                   // each main category is followed by its own sub-categories
    }

    /** Only main categories can be parents, so the menu stays two levels deep. */
    public static function parents(): array
    {
        return Database::all('SELECT id, name FROM categories WHERE parent_id IS NULL ORDER BY sort_order, name');
    }

    public static function find(int $id): ?array
    {
        return Database::one('SELECT id, parent_id, name, slug, sort_order FROM categories WHERE id = :id', ['id' => $id]);
    }

    /** I clean what the form sent. The values go back into the form if there is an error. */
    public static function readForm(): array
    {
        return [
            'name' => Validator::cleanText(post('name'), self::NAME_MAX + 1),
            'parent_id' => post('parent_id'),
            'sort_order' => post('sort_order'),
        ];
    }

    /**
     * I check a category form. $id is null for a new category.
     * Returns a list of errors by field; an empty list means everything is fine.
     */
    public static function validate(array $values, ?int $id): array
    {
        $errors = [];
        $nameError = Validator::requiredText($values['name'], 'a category name', 2, self::NAME_MAX);
        if ($nameError !== null) {
            $errors['name'] = $nameError;
        } elseif (!preg_match(self::NAME_PATTERN, $values['name'])) {
            $errors['name'] = 'Use letters, numbers, spaces and & \' ( ) . , + / - only.';
        } elseif (Database::one('SELECT id FROM categories WHERE name = :name AND id <> :id', ['name' => $values['name'], 'id' => $id ?? 0])) {
            $errors['name'] = 'A category with this name already exists.';
        }

        if ($values['parent_id'] !== '') {                   // empty means "this is a main category"
            $parentId = ctype_digit($values['parent_id']) ? (int) $values['parent_id'] : 0;
            $parent = $parentId > 0 ? self::find($parentId) : null;
            if (!$parent || $parent['parent_id'] !== null) {
                $errors['parent_id'] = 'Choose a main category from the list.';   // missing, or itself a sub-category
            } elseif ($id !== null && $parentId === $id) {
                $errors['parent_id'] = 'A category cannot sit inside itself.';
            } elseif ($id !== null && Database::one('SELECT id FROM categories WHERE parent_id = :id LIMIT 1', ['id' => $id])) {
                $errors['parent_id'] = 'This category has sub-categories, so it must stay a main category.';
            }
        }

        if ($values['sort_order'] !== '' && (!ctype_digit($values['sort_order']) || (int) $values['sort_order'] > self::SORT_MAX)) {
            $errors['sort_order'] = 'Enter a whole number from 0 to ' . self::SORT_MAX . ', or leave it blank.';
        }
        return $errors;
    }

    public static function create(array $values): int
    {
        Database::run(
            'INSERT INTO categories (parent_id, name, slug, sort_order) VALUES (:parent, :name, :slug, :sort)',
            [
                'parent' => $values['parent_id'] !== '' ? (int) $values['parent_id'] : null,
                'name' => $values['name'],
                'slug' => uniqueSlug('categories', $values['name']),
                'sort' => (int) $values['sort_order'],     // blank becomes 0
            ]
        );
        return (int) Database::pdo()->lastInsertId();
    }

    /** Rename or move a category. The slug stays the same on purpose (see the top of this file). */
    public static function update(int $id, array $values): void
    {
        Database::run(
            'UPDATE categories SET parent_id = :parent, name = :name, sort_order = :sort WHERE id = :id',
            [
                'parent' => $values['parent_id'] !== '' ? (int) $values['parent_id'] : null,
                'name' => $values['name'],
                'sort' => (int) $values['sort_order'],
                'id' => $id,
            ]
        );
    }

    /** I remove a category only when no product and no sub-category uses it. Returns an error message, or null when removed. */
    public static function delete(int $id): ?string
    {
        if (Database::one('SELECT id FROM products WHERE category_id = :id LIMIT 1', ['id' => $id])) {
            return 'Move its products to another category first.';
        }
        if (Database::one('SELECT id FROM categories WHERE parent_id = :id LIMIT 1', ['id' => $id])) {
            return 'Remove or move its sub-categories first.';
        }
        Database::run('DELETE FROM categories WHERE id = :id', ['id' => $id]);
        return null;
    }
}

final class BrandAdmin
{
    public const NAME_MAX = 60;

    /** Every brand with how many products use it. */
    public static function all(): array
    {
        return Database::all(
            'SELECT b.id, b.name, b.slug, (SELECT COUNT(*) FROM products p WHERE p.brand_id = b.id) AS product_count
               FROM brands b ORDER BY b.name'
        );
    }

    public static function find(int $id): ?array
    {
        return Database::one('SELECT id, name, slug FROM brands WHERE id = :id', ['id' => $id]);
    }

    public static function readForm(): array
    {
        return ['name' => Validator::cleanText(post('name'), self::NAME_MAX + 1)];
    }

    public static function validate(array $values, ?int $id): array
    {
        $error = Validator::requiredText($values['name'], 'a brand name', 2, self::NAME_MAX);
        if ($error === null && !preg_match(CategoryAdmin::NAME_PATTERN, $values['name'])) {
            $error = 'Use letters, numbers, spaces and & \' ( ) . , + / - only.';   // the same rule as categories
        }
        if ($error === null && Database::one('SELECT id FROM brands WHERE name = :name AND id <> :id', ['name' => $values['name'], 'id' => $id ?? 0])) {
            $error = 'A brand with this name already exists.';
        }
        return $error !== null ? ['name' => $error] : [];
    }

    public static function create(array $values): int
    {
        Database::run('INSERT INTO brands (name, slug) VALUES (:name, :slug)', [
            'name' => $values['name'],
            'slug' => uniqueSlug('brands', $values['name']),
        ]);
        return (int) Database::pdo()->lastInsertId();
    }

    public static function update(int $id, array $values): void
    {
        Database::run('UPDATE brands SET name = :name WHERE id = :id', ['name' => $values['name'], 'id' => $id]);
    }

    /** Returns an error message, or null when the brand was removed. */
    public static function delete(int $id): ?string
    {
        if (Database::one('SELECT id FROM products WHERE brand_id = :id LIMIT 1', ['id' => $id])) {
            return 'Move its products to another brand first.';
        }
        Database::run('DELETE FROM brands WHERE id = :id', ['id' => $id]);
        return null;
    }
}

/**
 * I turn a name into a slug that no other row in that table uses yet: "Face Care" becomes face-care, then face-care-2 and so on.
 * $table is only ever 'categories' or 'brands', written in my own code, never taken from the visitor.
 */
function uniqueSlug(string $table, string $name): string
{
    if (!in_array($table, ['categories', 'brands'], true)) {
        throw new InvalidArgumentException('Unknown table');
    }
    // common accents become plain letters and apostrophes disappear, so "L’Oréal" becomes loreal, not l-or-al
    $plain = strtr(mb_strtolower($name), ['’' => '', "'" => '', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'á' => 'a', 'à' => 'a',
        'â' => 'a', 'ä' => 'a', 'í' => 'i', 'ï' => 'i', 'ó' => 'o', 'ô' => 'o', 'ö' => 'o', 'ú' => 'u', 'ü' => 'u', 'ç' => 'c', 'ñ' => 'n']);
    $base = mb_substr(AdminCatalog::slugify($plain), 0, 130);
    $slug = $base;
    for ($n = 2; Database::one("SELECT id FROM $table WHERE slug = :slug", ['slug' => $slug]); $n++) {
        $slug = $base . '-' . $n;
    }
    return $slug;
}

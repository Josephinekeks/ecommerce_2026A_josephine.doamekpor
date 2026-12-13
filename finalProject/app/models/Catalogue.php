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
declare(strict_types=1);

/*
 * Catalogue.php: everything the shop reads about products, categories and brands.
 * Controllers never write SQL themselves. They ask this class, which keeps all product queries in one place.
 */
final class Catalogue
{
    public const PER_PAGE = 12;                              // products shown per page of the shop

    // ---------- categories and brands ----------

    /** Main categories with how many active products each holds (sub-categories included). */
    public static function topCategories(): array
    {
        return Database::all(
            'SELECT c.id, c.name, c.slug,
                    (SELECT COUNT(DISTINCT p.id) FROM products p
                      WHERE p.is_active = 1 AND (p.category_id = c.id
                         OR p.category_id IN (SELECT id FROM categories WHERE parent_id = c.id))) AS product_count
               FROM categories c WHERE c.parent_id IS NULL ORDER BY c.sort_order, c.name'
        );
    }

    /** Every category, main and sub, for the filter drop-down and the footer. */
    public static function allCategories(): array
    {
        return Database::all('SELECT id, parent_id, name, slug FROM categories ORDER BY sort_order, name');
    }

    public static function findCategory(string $slug): ?array
    {
        return Database::one('SELECT id, parent_id, name, slug FROM categories WHERE slug = :slug', ['slug' => $slug]);
    }

    /** The brands with the most active products, for the footer. */
    public static function topBrands(int $limit = 6): array
    {
        return Database::all(
            'SELECT b.name, b.slug FROM brands b JOIN products p ON p.brand_id = b.id AND p.is_active = 1
           GROUP BY b.id, b.name ORDER BY COUNT(p.id) DESC, b.name LIMIT :limit',
            ['limit' => $limit]
        );
    }

    /** Brands that have at least one product on sale, with how many, for the shop's side panel. */
    public static function shopBrands(): array
    {
        return Database::all(
            'SELECT b.name, b.slug, COUNT(p.id) AS product_count
               FROM brands b JOIN products p ON p.brand_id = b.id AND p.is_active = 1
           GROUP BY b.id, b.name, b.slug ORDER BY b.name'
        );
    }

    public static function findBrand(string $slug): ?array
    {
        return Database::one('SELECT id, name, slug FROM brands WHERE slug = :slug', ['slug' => $slug]);
    }

    // ---------- searching the shop ----------

    /** I build the WHERE part once, so search() and count() always agree on which products match. */
    private static function filters(array $filter, array &$params): string
    {
        $where = 'p.is_active = 1';                          // customers only ever see active products
        $q = trim((string) ($filter['q'] ?? ''));            // the search words
        if ($q !== '') {
            $like = '%' . addcslashes($q, '%_\\') . '%';     // I escape % and _ so a visitor cannot use them as wildcards
            $where .= ' AND (p.name LIKE :q1 OR b.name LIKE :q2 OR c.name LIKE :q3)'; // match product, brand or category name
            $params['q1'] = $params['q2'] = $params['q3'] = $like;
        }
        $category = (string) ($filter['category'] ?? '');    // the category slug
        if ($category !== '') {                              // a main category also includes its sub-categories
            $where .= ' AND (c.slug = :cat1 OR c.parent_id = (SELECT id FROM categories WHERE slug = :cat2))';
            $params['cat1'] = $params['cat2'] = $category;
        }
        $brand = (string) ($filter['brand'] ?? '');          // the brand slug
        if ($brand !== '') {
            $where .= ' AND b.slug = :brand';
            $params['brand'] = $brand;
        }
        return $where;
    }

    /** One page of matching products, each with its price range and the stock that can really be sold. */
    public static function search(array $filter, int $limit = self::PER_PAGE, int $offset = 0): array
    {
        $params = [];
        $where = self::filters($filter, $params);
        $params['limit'] = $limit;
        $params['offset'] = $offset;
        return Database::all(
            "SELECT p.id, p.name, p.slug, p.image_path, b.name AS brand, c.name AS category,
                    MIN(v.price) AS price_from, MAX(v.price) AS price_to, COUNT(v.id) AS variant_count,
                    COALESCE(SUM(s.available_qty), 0) AS available
               FROM products p
               JOIN brands b ON b.id = p.brand_id
               JOIN categories c ON c.id = p.category_id
               JOIN product_variants v ON v.product_id = p.id AND v.is_active = 1
          LEFT JOIN (SELECT sb2.variant_id, SUM(sb2.qty_remaining) AS available_qty FROM stock_batches sb2 WHERE sb2.qty_remaining > 0 AND (sb2.expiry_date IS NULL OR sb2.expiry_date >= CURRENT_DATE) GROUP BY sb2.variant_id) s ON s.variant_id = v.id
              WHERE $where
           GROUP BY p.id, p.name, p.slug, p.image_path, p.created_at, b.name, c.name
           ORDER BY (COALESCE(SUM(s.available_qty), 0) > 0) DESC, p.created_at DESC, p.id DESC
              LIMIT :limit OFFSET :offset",                  // in-stock products first, newest first
            $params
        );
    }

    /** How many products match, for the page count. */
    public static function count(array $filter): int
    {
        $params = [];
        $where = self::filters($filter, $params);
        $row = Database::one(
            "SELECT COUNT(DISTINCT p.id) AS n FROM products p
               JOIN brands b ON b.id = p.brand_id
               JOIN categories c ON c.id = p.category_id
               JOIN product_variants v ON v.product_id = p.id AND v.is_active = 1
              WHERE $where",
            $params
        );
        return (int) ($row['n'] ?? 0);
    }

    // ---------- one product ----------

    public static function findProduct(string $slug): ?array
    {
        return Database::one(
            'SELECT p.id, p.name, p.slug, p.description, p.ingredients, p.how_to_use, p.image_path,
                    b.name AS brand, c.name AS category, c.slug AS category_slug
               FROM products p JOIN brands b ON b.id = p.brand_id JOIN categories c ON c.id = p.category_id
              WHERE p.slug = :slug AND p.is_active = 1',
            ['slug' => $slug]
        );
    }

    /** The sizes or shades of a product with sellable quantity. I never select expiry dates here, so they stay private. */
    public static function variants(int $productId): array
    {
        return Database::all(
            'SELECT v.id, v.label, v.sku, v.price, v.low_stock_threshold, COALESCE(s.available_qty, 0) AS available_qty
               FROM product_variants v LEFT JOIN (SELECT sb2.variant_id, SUM(sb2.qty_remaining) AS available_qty FROM stock_batches sb2 WHERE sb2.qty_remaining > 0 AND (sb2.expiry_date IS NULL OR sb2.expiry_date >= CURRENT_DATE) GROUP BY sb2.variant_id) s ON s.variant_id = v.id
              WHERE v.product_id = :id AND v.is_active = 1 ORDER BY v.price, v.id',
            ['id' => $productId]
        );
    }
}

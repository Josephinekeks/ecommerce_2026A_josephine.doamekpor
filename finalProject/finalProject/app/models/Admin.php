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
 * Admin.php: database operations for the admin portal (staff accounts, products,
 * variants, private stock batches with expiry dates, and order fulfilment).
 */

final class AdminUser
{
    public static function findByEmail(string $email): ?array
    {
        return Database::one('SELECT * FROM admins WHERE email = :email', ['email' => $email]);
    }

    public static function findById(int $id): ?array
    {
        return Database::one('SELECT * FROM admins WHERE id = :id', ['id' => $id]);
    }

    public static function all(): array
    {
        return Database::all('SELECT id, name, email, role, is_active, last_login_at, created_at FROM admins ORDER BY role, name');
    }

    public static function create(string $name, string $email, string $passwordHash, string $role): int
    {
        try {
            Database::run(
                'INSERT INTO admins (name, email, password_hash, role) VALUES (:name, :email, :hash, :role)',
                ['name' => $name, 'email' => $email, 'hash' => $passwordHash, 'role' => $role]
            );
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                return 0;
            }
            throw $e;
        }
        return (int) Database::pdo()->lastInsertId();
    }

    public static function setActive(int $id, bool $active): void
    {
        Database::run('UPDATE admins SET is_active = :active WHERE id = :id', ['active' => $active ? 1 : 0, 'id' => $id]);
    }
}

final class AdminCatalog
{
    public static function brands(): array
    {
        return Database::all('SELECT id, name, slug FROM brands ORDER BY name');
    }

    public static function categories(): array
    {
        return Database::all('SELECT id, parent_id, name, slug FROM categories ORDER BY sort_order, name');
    }

    public static function findOrCreateBrand(string $name): int
    {
        $slug = self::slugify($name);
        $existing = Database::one('SELECT id FROM brands WHERE slug = :slug OR name = :name LIMIT 1', ['slug' => $slug, 'name' => $name]);
        if ($existing !== null) {
            return (int) $existing['id'];
        }
        Database::run('INSERT INTO brands (name, slug) VALUES (:name, :slug)', ['name' => $name, 'slug' => $slug]);
        return (int) Database::pdo()->lastInsertId();
    }

    public static function allProducts(): array
    {
        return Database::all(
            'SELECT p.id, p.name, p.slug, p.is_active, p.image_path, b.name AS brand, c.name AS category,
                    COUNT(DISTINCT v.id) AS variant_count,
                    COALESCE(SUM(s.available_qty), 0) AS available_qty,
                    (SELECT MIN(sb.expiry_date)
                       FROM stock_batches sb
                       JOIN product_variants pv ON pv.id = sb.variant_id
                      WHERE pv.product_id = p.id AND sb.qty_remaining > 0 AND sb.expiry_date IS NOT NULL) AS earliest_expiry
               FROM products p
               JOIN brands b ON b.id = p.brand_id
               JOIN categories c ON c.id = p.category_id
          LEFT JOIN product_variants v ON v.product_id = p.id AND v.is_active = 1
          LEFT JOIN (SELECT sb2.variant_id, SUM(sb2.qty_remaining) AS available_qty FROM stock_batches sb2 WHERE sb2.qty_remaining > 0 AND (sb2.expiry_date IS NULL OR sb2.expiry_date >= CURRENT_DATE) GROUP BY sb2.variant_id) s ON s.variant_id = v.id
           GROUP BY p.id, p.name, p.slug, p.is_active, p.image_path, b.name, c.name
           ORDER BY p.created_at DESC, p.id DESC'
        );
    }

    public static function findProduct(int $id): ?array
    {
        return Database::one('SELECT * FROM products WHERE id = :id', ['id' => $id]);
    }

    public static function variants(int $productId): array
    {
        return Database::all(
            'SELECT v.*, COALESCE(s.available_qty, 0) AS available_qty
               FROM product_variants v
          LEFT JOIN (SELECT sb2.variant_id, SUM(sb2.qty_remaining) AS available_qty FROM stock_batches sb2 WHERE sb2.qty_remaining > 0 AND (sb2.expiry_date IS NULL OR sb2.expiry_date >= CURRENT_DATE) GROUP BY sb2.variant_id) s ON s.variant_id = v.id
              WHERE v.product_id = :pid
              ORDER BY v.id',
            ['pid' => $productId]
        );
    }

    public static function batches(int $productId): array
    {
        return Database::all(
            'SELECT sb.*, v.label AS variant_label
               FROM stock_batches sb
               JOIN product_variants v ON v.id = sb.variant_id
              WHERE v.product_id = :pid
              ORDER BY (sb.expiry_date IS NULL) ASC, sb.expiry_date ASC, sb.id DESC',
            ['pid' => $productId]
        );
    }

    public static function saveProduct(?int $id, array $data): int
    {
        $slug = self::uniqueProductSlug($data['name'], $id);
        if ($id === null) {
            Database::run(
                'INSERT INTO products (brand_id, category_id, name, slug, description, ingredients, how_to_use, image_path, is_active)
                 VALUES (:brand, :cat, :name, :slug, :desc, :ing, :how, :img, :active)',
                [
                    'brand' => $data['brand_id'],
                    'cat' => $data['category_id'],
                    'name' => $data['name'],
                    'slug' => $slug,
                    'desc' => $data['description'] ?: null,
                    'ing' => $data['ingredients'] ?: null,
                    'how' => $data['how_to_use'] ?: null,
                    'img' => $data['image_path'],
                    'active' => $data['is_active'] ? 1 : 0,
                ]
            );
            return (int) Database::pdo()->lastInsertId();
        }

        Database::run(
            'UPDATE products
                SET brand_id = :brand, category_id = :cat, name = :name, slug = :slug,
                    description = :desc, ingredients = :ing, how_to_use = :how,
                    image_path = :img, is_active = :active
              WHERE id = :id',
            [
                'brand' => $data['brand_id'],
                'cat' => $data['category_id'],
                'name' => $data['name'],
                'slug' => $slug,
                'desc' => $data['description'] ?: null,
                'ing' => $data['ingredients'] ?: null,
                'how' => $data['how_to_use'] ?: null,
                'img' => $data['image_path'],
                'active' => $data['is_active'] ? 1 : 0,
                'id' => $id,
            ]
        );
        return $id;
    }

    public static function addVariant(int $productId, string $label, string $sku, float $price, int $lowThreshold): bool
    {
        try {
            Database::run(
                'INSERT INTO product_variants (product_id, label, sku, price, low_stock_threshold)
                 VALUES (:pid, :label, :sku, :price, :low)',
                [
                    'pid' => $productId,
                    'label' => $label,
                    'sku' => strtoupper($sku),
                    'price' => number_format($price, 2, '.', ''),
                    'low' => $lowThreshold,
                ]
            );
            return true;
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                return false;
            }
            throw $e;
        }
    }

    public static function updateVariant(int $variantId, int $productId, float $price, int $lowThreshold, bool $active): void
    {
        Database::run(
            'UPDATE product_variants SET price = :price, low_stock_threshold = :low, is_active = :active
              WHERE id = :vid AND product_id = :pid',
            [
                'price' => number_format($price, 2, '.', ''),
                'low' => $lowThreshold,
                'active' => $active ? 1 : 0,
                'vid' => $variantId,
                'pid' => $productId,
            ]
        );
    }

    public static function addBatch(int $variantId, int $productId, ?string $batchCode, ?string $expiryDate, int $qty, int $adminId): bool
    {
        $variant = Database::one('SELECT id FROM product_variants WHERE id = :vid AND product_id = :pid', ['vid' => $variantId, 'pid' => $productId]);
        if ($variant === null) {
            return false;
        }

        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            Database::run(
                'INSERT INTO stock_batches (variant_id, batch_code, expiry_date, qty_received, qty_remaining)
                 VALUES (:vid, :code, :expiry, :qty_r, :qty_rem)',
                [
                    'vid' => $variantId,
                    'code' => $batchCode ?: null,
                    'expiry' => $expiryDate ?: null,
                    'qty_r' => $qty,
                    'qty_rem' => $qty,
                ]
            );
            $batchId = (int) $pdo->lastInsertId();
            Database::run(
                "INSERT INTO stock_movements (variant_id, batch_id, delta, reason, admin_id)
                 VALUES (:vid, :bid, :delta, 'restock', :aid)",
                ['vid' => $variantId, 'bid' => $batchId, 'delta' => $qty, 'aid' => $adminId]
            );
            $pdo->commit();
            return true;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public static function writeOffBatch(int $batchId, int $productId, int $adminId): bool
    {
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $batch = Database::one(
                'SELECT sb.id, sb.variant_id, sb.qty_remaining
                   FROM stock_batches sb
                   JOIN product_variants v ON v.id = sb.variant_id
                  WHERE sb.id = :bid AND v.product_id = :pid FOR UPDATE',
                ['bid' => $batchId, 'pid' => $productId]
            );
            if ($batch === null || (int) $batch['qty_remaining'] <= 0) {
                $pdo->rollBack();
                return false;
            }
            $rem = (int) $batch['qty_remaining'];
            Database::run('UPDATE stock_batches SET qty_remaining = 0 WHERE id = :bid', ['bid' => $batchId]);
            Database::run(
                "INSERT INTO stock_movements (variant_id, batch_id, delta, reason, admin_id)
                 VALUES (:vid, :bid, :delta, 'expired_writeoff', :aid)",
                ['vid' => (int) $batch['variant_id'], 'bid' => $batchId, 'delta' => -$rem, 'aid' => $adminId]
            );
            $pdo->commit();
            return true;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public static function slugify(string $text): string
    {
        $slug = strtolower(trim(preg_replace('/[^A-Za-z0-9]+/', '-', $text) ?? '', '-'));
        return $slug !== '' ? mb_substr($slug, 0, 190) : 'item-' . bin2hex(random_bytes(3));
    }

    private static function uniqueProductSlug(string $name, ?int $ignoreId): string
    {
        $base = self::slugify($name);
        $slug = $base;
        $i = 2;
        while (true) {
            $row = $ignoreId === null
                ? Database::one('SELECT id FROM products WHERE slug = :slug', ['slug' => $slug])
                : Database::one('SELECT id FROM products WHERE slug = :slug AND id != :id', ['slug' => $slug, 'id' => $ignoreId]);
            if ($row === null) {
                return $slug;
            }
            $slug = mb_substr($base, 0, 180) . '-' . $i;
            $i++;
        }
    }
}

final class AdminOrders
{
    public static function list(string $status = '', string $q = ''): array
    {
        $where = '1=1';
        $params = [];
        if ($status !== '' && in_array($status, ['pending_payment', 'paid', 'processing', 'dispatched', 'delivered', 'cancelled', 'refunded'], true)) {
            $where .= ' AND status = :status';
            $params['status'] = $status;
        }
        if ($q !== '') {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $where .= ' AND (public_ref LIKE :q1 OR customer_name LIKE :q2 OR email LIKE :q3)';
            $params['q1'] = $params['q2'] = $params['q3'] = $like;
        }
        return Database::all(
            "SELECT id, public_ref, customer_name, email, phone, fulfilment_method, total_charged, status, created_at
               FROM orders
              WHERE $where
              ORDER BY created_at DESC, id DESC
              LIMIT 100",
            $params
        );
    }

    public static function find(int $id): ?array
    {
        return Database::one('SELECT * FROM orders WHERE id = :id', ['id' => $id]);
    }

    public static function paymentForOrder(int $orderId): ?array
    {
        return Database::one('SELECT * FROM payments WHERE order_id = :oid ORDER BY id DESC LIMIT 1', ['oid' => $orderId]);
    }

    /** Transition order status safely inside a transaction and return updated order. */
    public static function updateStatus(int $orderId, string $toStatus, int $adminId, ?string $courierName = null, ?string $trackingRef = null): array
    {
        $allowed = [
            'paid' => ['processing', 'dispatched'],
            'processing' => ['dispatched'],
            'dispatched' => ['delivered'],
        ];

        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $order = Database::one('SELECT * FROM orders WHERE id = :id FOR UPDATE', ['id' => $orderId]);
            if ($order === null) {
                $pdo->rollBack();
                return ['ok' => false, 'error' => 'Order not found.'];
            }
            $fromStatus = (string) $order['status'];
            if (!in_array($toStatus, $allowed[$fromStatus] ?? [], true)) {
                $pdo->rollBack();
                return ['ok' => false, 'error' => 'Cannot change status from ' . $fromStatus . ' to ' . $toStatus . '.'];
            }

            $note = match ($toStatus) {
                'processing' => 'Order is being packed',
                'dispatched' => $order['fulfilment_method'] === 'pickup' ? 'Ready for pickup' : 'Dispatched' . ($courierName ? ' via ' . $courierName : '') . ($trackingRef ? ' (Ref: ' . $trackingRef . ')' : ''),
                'delivered' => $order['fulfilment_method'] === 'pickup' ? 'Collected by the customer' : 'Marked as delivered',
                default => null,
            };

            if ($toStatus === 'dispatched') {
                Database::run(
                    'UPDATE orders SET status = :to, courier_name = :courier, courier_tracking_ref = :ref, dispatched_at = NOW() WHERE id = :id',
                    ['to' => $toStatus, 'courier' => $courierName ?: null, 'ref' => $trackingRef ?: null, 'id' => $orderId]
                );
            } elseif ($toStatus === 'delivered') {
                Database::run('UPDATE orders SET status = :to, delivered_at = NOW() WHERE id = :id', ['to' => $toStatus, 'id' => $orderId]);
            } else {
                Database::run('UPDATE orders SET status = :to WHERE id = :id', ['to' => $toStatus, 'id' => $orderId]);
            }

            Database::run(
                'INSERT INTO order_status_history (order_id, from_status, to_status, admin_id, note)
                 VALUES (:oid, :from, :to, :aid, :note)',
                ['oid' => $orderId, 'from' => $fromStatus, 'to' => $toStatus, 'aid' => $adminId, 'note' => $note]
            );

            $updated = Database::one('SELECT * FROM orders WHERE id = :id', ['id' => $orderId]);
            $pdo->commit();
            return ['ok' => true, 'order' => $updated];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public static function returnRequests(): array
    {
        return Database::all(
            'SELECT r.*, o.public_ref, o.customer_name, o.email, o.phone, o.dispatched_at
               FROM return_requests r
               JOIN orders o ON o.id = r.order_id
              ORDER BY (r.status = \'requested\') DESC, r.requested_at DESC, r.id DESC
              LIMIT 100'
        );
    }

    public static function decideReturn(int $requestId, string $decision, int $ownerId): ?array
    {
        if (!in_array($decision, ['approved', 'rejected', 'completed'], true)) {
            return null;
        }
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $req = Database::one('SELECT * FROM return_requests WHERE id = :id FOR UPDATE', ['id' => $requestId]);
            if ($req === null) {
                $pdo->rollBack();
                return null;
            }

            // Only these moves are allowed: a new request is approved or rejected, and an approved one is completed.
            // Without this check, a hand-made form could jump straight to "completed" or reopen a closed request.
            $allowed = [
                'requested' => ['approved', 'rejected'],
                'approved' => ['completed'],
            ];
            if (!in_array($decision, $allowed[$req['status']] ?? [], true)) {
                $pdo->rollBack();
                return null;
            }
            Database::run(
                'UPDATE return_requests SET status = :status, decided_by = :aid, decided_at = NOW() WHERE id = :id',
                ['status' => $decision, 'aid' => $ownerId, 'id' => $requestId]
            );
            $order = Database::one('SELECT * FROM orders WHERE id = :id', ['id' => (int) $req['order_id']]);
            $pdo->commit();
            return ['request' => $req, 'order' => $order, 'status' => $decision];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}

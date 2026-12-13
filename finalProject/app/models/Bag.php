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
 * Bag.php: the shopping bag, stored in the session as [variant_id => quantity].
 * Prices and stock always come from the database on read. The browser never gets to name a price,
 * and an expired batch never counts as stock because the stock query skips expired batches.
 */
final class Bag
{
    public const MAX_PER_LINE = 20;                          // most units of one size or shade in a single bag
    public const MAX_LINES = 30;                             // most different options in one bag

    /** I return the bag as clean integers, and I drop anything that is not a real quantity. */
    public static function raw(): array
    {
        $cart = $_SESSION['cart'] ?? [];
        if (!is_array($cart)) {
            $_SESSION['cart'] = [];
            return [];
        }
        $clean = [];
        foreach ($cart as $id => $qty) {
            $variantId = filter_var($id, FILTER_VALIDATE_INT);
            $quantity = filter_var($qty, FILTER_VALIDATE_INT);
            if ($variantId === false || $variantId < 1 || $quantity === false || $quantity < 1) {
                continue;
            }
            $clean[(int) $variantId] = min((int) $quantity, self::MAX_PER_LINE);
            if (count($clean) >= self::MAX_LINES) {
                break;
            }
        }
        $_SESSION['cart'] = $clean;
        return $clean;
    }

    /**
     * I load the sellable options for these ids. Inactive products, inactive options and expired
     * batches are excluded. Expiry dates are not selected, so they stay private.
     */
    public static function sellable(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(
            array_map(static fn ($id) => (int) $id, $ids),
            static fn (int $id) => $id > 0
        )));
        if (!$ids) {
            return [];
        }
        $params = [];
        $placeholders = [];
        foreach ($ids as $i => $id) {
            $key = 'id' . $i;
            $placeholders[] = ':' . $key;
            $params[$key] = $id;
        }
        return Database::all(
            'SELECT v.id, v.label, v.price, v.low_stock_threshold, COALESCE(s.available_qty, 0) AS available_qty,
                    p.name AS product_name, p.slug, p.image_path
               FROM product_variants v
               JOIN products p ON p.id = v.product_id AND p.is_active = 1
               LEFT JOIN (SELECT sb2.variant_id, SUM(sb2.qty_remaining) AS available_qty FROM stock_batches sb2 WHERE sb2.qty_remaining > 0 AND (sb2.expiry_date IS NULL OR sb2.expiry_date >= CURRENT_DATE) GROUP BY sb2.variant_id) s ON s.variant_id = v.id
              WHERE v.is_active = 1 AND v.id IN (' . implode(', ', $placeholders) . ')',
            $params
        );
    }

    /**
     * I compare the bag with live stock. Items that can no longer be sold are removed, and quantities
     * above the stock (or above MAX_PER_LINE) are reduced. Notices are kept for the bag page.
     *
     * @return array{lines: array<int, array<string, mixed>>, notices: array<int, string>}
     */
    public static function sync(): array
    {
        $raw = self::raw();
        if (!$raw) {
            return ['lines' => []];
        }
        $byId = [];
        foreach (self::sellable(array_keys($raw)) as $row) {
            $byId[(int) $row['id']] = $row;
        }

        $lines = [];
        $next = [];
        $notices = [];
        foreach ($raw as $id => $qty) {
            $row = $byId[$id] ?? null;
            $available = (int) ($row['available_qty'] ?? 0);
            if ($row === null || $available < 1) {
                $notices[] = 'An item is no longer in stock, so it was removed from your bag.';
                continue;
            }
            $kept = min($qty, $available, self::MAX_PER_LINE);
            if ($kept < $qty) {
                $notices[] = $row['product_name'] . ' (' . $row['label'] . ') was reduced to ' . $kept . ' because that is all that can be sold.';
            }
            $next[$id] = $kept;
            $row['qty'] = $kept;
            $row['line_total'] = round((float) $row['price'] * $kept, 2);
            $row['cap'] = min($available, self::MAX_PER_LINE);
            $lines[] = $row;
        }
        $_SESSION['cart'] = $next;
        self::remember($notices);                           // the bag page reads these; the header count must not throw them away
        return ['lines' => $lines];
    }

    /** Stock messages saved since the last visit to the bag page. */
    public static function notices(): array
    {
        $notices = $_SESSION['_bag_notices'] ?? [];
        unset($_SESSION['_bag_notices']);
        if (!is_array($notices)) {
            return [];
        }
        return array_values(array_filter($notices, 'is_string'));
    }

    /** How many units are in the bag after the stock check. */
    public static function count(): int
    {
        return array_sum(array_column(self::sync()['lines'], 'qty'));
    }

    /** @param array<int, array<string, mixed>> $lines */
    public static function subtotal(array $lines): float
    {
        $total = 0.0;
        foreach ($lines as $line) {
            $total += (float) ($line['line_total'] ?? 0);
        }
        return round($total, 2);
    }

    /**
     * I add a quantity of one option. The price is never taken from the form.
     * @return array{ok: bool, message: string}
     */
    public static function add(int $variantId, int $qty): array
    {
        if ($variantId < 1 || $qty < 1 || $qty > self::MAX_PER_LINE) {
            return self::fail('Enter a whole number of items, up to ' . self::MAX_PER_LINE . '.');
        }
        $row = self::sellable([$variantId])[0] ?? null;
        if ($row === null) {
            return self::fail('That option is not available.');
        }
        $available = (int) $row['available_qty'];
        if ($available < 1) {
            return self::fail($row['product_name'] . ' (' . $row['label'] . ') is out of stock.');
        }
        $raw = self::raw();
        if (!isset($raw[$variantId]) && count($raw) >= self::MAX_LINES) {
            return self::fail('Your bag is full. Remove something before adding another product.');
        }
        $current = $raw[$variantId] ?? 0;
        $cap = min($available, self::MAX_PER_LINE);
        if ($current + $qty > $cap) {
            $room = $cap - $current;
            $label = $row['product_name'] . ' (' . $row['label'] . ')';
            return self::fail($room < 1
                ? 'Your bag already has the most that can be sold of ' . $label . '.'
                : 'You can add ' . $room . ' more of ' . $label . '.');
        }
        $raw[$variantId] = $current + $qty;
        $_SESSION['cart'] = $raw;
        return ['ok' => true, 'message' => 'Added ' . $row['product_name'] . ' (' . $row['label'] . ') to your bag.'];
    }

    /**
     * I set the quantity of one option already in the bag.
     * @return array{ok: bool, message: string}
     */
    public static function update(int $variantId, int $qty): array
    {
        if ($variantId < 1 || $qty < 1 || $qty > self::MAX_PER_LINE) {
            return self::fail('Enter a whole number of items, up to ' . self::MAX_PER_LINE . '.');
        }
        $raw = self::raw();
        if (!isset($raw[$variantId])) {
            return self::fail('That item is not in your bag.');
        }
        $row = self::sellable([$variantId])[0] ?? null;
        $available = (int) ($row['available_qty'] ?? 0);
        if ($row === null || $available < 1) {
            unset($raw[$variantId]);
            $_SESSION['cart'] = $raw;
            return self::fail('That option is no longer in stock, so it was removed from your bag.');
        }
        $cap = min($available, self::MAX_PER_LINE);
        if ($qty > $cap) {
            return self::fail('Only ' . $cap . ' of ' . $row['product_name'] . ' (' . $row['label'] . ') can be sold.');
        }
        $raw[$variantId] = $qty;
        $_SESSION['cart'] = $raw;
        return ['ok' => true, 'message' => 'Updated ' . $row['product_name'] . ' (' . $row['label'] . ').'];
    }

    /** I remove one option. A missing id is not an error, so a replayed form does not reveal anything. */
    public static function remove(int $variantId): array
    {
        $raw = self::raw();
        unset($raw[$variantId]);
        $_SESSION['cart'] = $raw;
        return ['ok' => true, 'message' => 'Removed from your bag.'];
    }

    /** @return array{ok: bool, message: string} */
    private static function fail(string $message): array
    {
        return ['ok' => false, 'message' => $message];
    }

    /** @param array<int, string> $notices */
    private static function remember(array $notices): void
    {
        if (!$notices) {
            return;
        }
        $existing = $_SESSION['_bag_notices'] ?? [];
        if (!is_array($existing)) {
            $existing = [];
        }
        $_SESSION['_bag_notices'] = array_slice(array_merge($existing, $notices), -10);
    }

}

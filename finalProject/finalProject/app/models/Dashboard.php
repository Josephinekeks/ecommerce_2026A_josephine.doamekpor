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
 * Dashboard.php: the numbers for the admin dashboard.
 * Every query only reads data, and none of them takes values from the visitor,
 * so there is nothing for an attacker to inject. Days and limits are fixed numbers I chose.
 */
final class Dashboard
{
    public const SALES_DAYS = 30;                            // the sales chart and best sellers cover the last 30 days
    public const NEAR_EXPIRY_DAYS = 60;                      // a batch expiring within 60 days is "nearly expired"

    /** Order statuses that count as a real sale (paid, and not cancelled or refunded). */
    private const SOLD = "('paid','processing','dispatched','delivered')";

    /** Sizes and shades at or below their low-stock level, including sold-out ones. Lowest stock first. */
    public static function lowStock(): array
    {
        return Database::all(
            'SELECT p.id AS product_id, p.name AS product_name, v.label, v.low_stock_threshold,
                    COALESCE(s.available_qty, 0) AS available_qty
               FROM product_variants v
               JOIN products p ON p.id = v.product_id AND p.is_active = 1
               LEFT JOIN (SELECT sb2.variant_id, SUM(sb2.qty_remaining) AS available_qty FROM stock_batches sb2 WHERE sb2.qty_remaining > 0 AND (sb2.expiry_date IS NULL OR sb2.expiry_date >= CURRENT_DATE) GROUP BY sb2.variant_id) s ON s.variant_id = v.id
              WHERE v.is_active = 1 AND COALESCE(s.available_qty, 0) <= v.low_stock_threshold
              ORDER BY available_qty ASC, p.name ASC
              LIMIT 50'
        );
    }

    /**
     * Batches that still have units and expire soon, plus expired ones that still hold units
     * (those can no longer be sold and should be written off). Soonest expiry first.
     */
    public static function nearExpiry(): array
    {
        return Database::all(
            'SELECT b.id AS batch_id, b.batch_code, b.expiry_date, b.qty_remaining,
                    p.id AS product_id, p.name AS product_name, v.label,
                    DATEDIFF(b.expiry_date, CURRENT_DATE) AS days_left
               FROM stock_batches b
               JOIN product_variants v ON v.id = b.variant_id
               JOIN products p ON p.id = v.product_id
              WHERE b.qty_remaining > 0
                AND b.expiry_date IS NOT NULL
                AND b.expiry_date <= DATE_ADD(CURRENT_DATE, INTERVAL ' . self::NEAR_EXPIRY_DAYS . ' DAY)
              ORDER BY b.expiry_date ASC
              LIMIT 50'
        );
    }

    /** The four headline numbers at the top of the page. */
    public static function summary(): array
    {
        $sales = Database::one(
            'SELECT COUNT(*) AS orders, COALESCE(SUM(total_charged), 0) AS revenue
               FROM orders
              WHERE status IN ' . self::SOLD . '
                AND created_at >= DATE_SUB(CURRENT_DATE, INTERVAL ' . (self::SALES_DAYS - 1) . ' DAY)'
        );
        $toPack = Database::one("SELECT COUNT(*) AS n FROM orders WHERE status IN ('paid', 'processing')");
        $returns = Database::one("SELECT COUNT(*) AS n FROM return_requests WHERE status IN ('requested', 'approved')");
        return [
            'revenue' => (float) ($sales['revenue'] ?? 0),
            'orders' => (int) ($sales['orders'] ?? 0),
            'to_pack' => (int) ($toPack['n'] ?? 0),
            'open_returns' => (int) ($returns['n'] ?? 0),
        ];
    }

    /**
     * Sales for each of the last SALES_DAYS days, oldest first. Days with no sales are included as 0,
     * so the chart never skips a day and the gaps are honest.
     *
     * @return array<int, array{date: string, revenue: float, orders: int}>
     */
    public static function dailySales(): array
    {
        $rows = Database::all(
            'SELECT DATE(created_at) AS day, COUNT(*) AS orders, SUM(total_charged) AS revenue
               FROM orders
              WHERE status IN ' . self::SOLD . '
                AND created_at >= DATE_SUB(CURRENT_DATE, INTERVAL ' . (self::SALES_DAYS - 1) . ' DAY)
              GROUP BY DATE(created_at)'
        );
        $byDay = [];
        foreach ($rows as $row) {
            $byDay[(string) $row['day']] = $row;
        }
        $days = [];
        for ($i = self::SALES_DAYS - 1; $i >= 0; $i--) {      // from 29 days ago up to today
            $date = date('Y-m-d', strtotime('-' . $i . ' day'));
            $days[] = [
                'date' => $date,
                'revenue' => round((float) ($byDay[$date]['revenue'] ?? 0), 2),
                'orders' => (int) ($byDay[$date]['orders'] ?? 0),
            ];
        }
        return $days;
    }

    /** The five sizes or shades that sold the most units in the last SALES_DAYS days. */
    public static function bestSellers(): array
    {
        return Database::all(
            'SELECT oi.product_name, oi.variant_label, SUM(oi.qty) AS units, SUM(oi.line_total) AS revenue
               FROM order_items oi
               JOIN orders o ON o.id = oi.order_id
              WHERE o.status IN ' . self::SOLD . '
                AND o.created_at >= DATE_SUB(CURRENT_DATE, INTERVAL ' . (self::SALES_DAYS - 1) . ' DAY)
              GROUP BY oi.variant_id, oi.product_name, oi.variant_label
              ORDER BY units DESC, revenue DESC
              LIMIT 5'
        );
    }
}

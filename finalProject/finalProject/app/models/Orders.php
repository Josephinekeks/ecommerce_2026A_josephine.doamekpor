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
 * Orders.php: creating orders, verifying Paystack payments, deducting batch stock atomically (FEFO),
 * and enforcing strict ownership/token checks when viewing an order.
 * Delivery is paid directly to the courier, so total_charged always equals the product subtotal.
 */
final class Order
{
    public const GHANA_REGIONS = [
        'Greater Accra', 'Ashanti', 'Central', 'Eastern', 'Western', 'Western North',
        'Volta', 'Oti', 'Northern', 'Savannah', 'North East', 'Upper East', 'Upper West',
        'Bono', 'Bono East', 'Ahafo',
    ];

    /**
     * Create a pending_payment order and an initiated payment row inside one transaction.
     * Prices and stock are re-verified from the database right before inserting.
     *
     * @return array{ok: bool, error?: string, order_id?: int, public_ref?: string, access_token?: string, payment_ref?: string, amount_pesewas?: int}
     */
    public static function createPending(array $input, array $bagMap, ?int $customerId): array
    {
        if (!$bagMap) {
            return ['ok' => false, 'error' => 'Your bag is empty.'];
        }

        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $sellable = Bag::sellable(array_keys($bagMap));
            $byId = [];
            foreach ($sellable as $row) {
                $byId[(int) $row['id']] = $row;
            }

            $items = [];
            $subtotal = 0.0;
            foreach ($bagMap as $variantId => $qty) {
                $row = $byId[(int) $variantId] ?? null;
                $available = (int) ($row['available_qty'] ?? 0);
                if ($row === null || $available < (int) $qty) {
                    $pdo->rollBack();
                    return ['ok' => false, 'error' => 'Stock changed while you were checking out. Please review your bag and try again.'];
                }
                $unitPrice = round((float) $row['price'], 2);
                $lineTotal = round($unitPrice * (int) $qty, 2);
                $subtotal += $lineTotal;
                $items[] = [
                    'variant_id' => (int) $variantId,
                    'product_name' => (string) $row['product_name'],
                    'variant_label' => (string) $row['label'],
                    'unit_price' => $unitPrice,
                    'qty' => (int) $qty,
                    'line_total' => $lineTotal,
                ];
            }
            $subtotal = round($subtotal, 2);
            if ($subtotal <= 0) {
                $pdo->rollBack();
                return ['ok' => false, 'error' => 'Order total must be greater than zero.'];
            }

            $publicRef = self::generatePublicRef();
            $accessToken = self::trackingToken($publicRef);  // can be worked out again later, so every email can carry the link
            $accessTokenHash = hash('sha256', $accessToken);
            $paymentRef = 'PGP_' . date('YmdHis') . '_' . bin2hex(random_bytes(6));
            $amountPesewas = (int) round($subtotal * 100);

            $isDelivery = $input['fulfilment_method'] === 'delivery';
            Database::run(
                'INSERT INTO orders (
                    public_ref, access_token_hash, customer_id, customer_name, email, phone,
                    fulfilment_method, region, city, address_line, digital_address, notes,
                    subtotal, total_charged, status, marketing_opt_in
                ) VALUES (
                    :public_ref, :token_hash, :customer_id, :customer_name, :email, :phone,
                    :fulfilment_method, :region, :city, :address_line, :digital_address, :notes,
                    :subtotal, :total_charged, :status, :marketing_opt_in
                )',
                [
                    'public_ref' => $publicRef,
                    'token_hash' => $accessTokenHash,
                    'customer_id' => $customerId,
                    'customer_name' => $input['customer_name'],
                    'email' => $input['email'],
                    'phone' => $input['phone'],
                    'fulfilment_method' => $input['fulfilment_method'],
                    'region' => $isDelivery ? $input['region'] : null,
                    'city' => $isDelivery ? $input['city'] : null,
                    'address_line' => $isDelivery ? $input['address_line'] : null,
                    'digital_address' => ($isDelivery && $input['digital_address'] !== '') ? $input['digital_address'] : null,
                    'notes' => $input['notes'] !== '' ? $input['notes'] : null,
                    'subtotal' => number_format($subtotal, 2, '.', ''),
                    'total_charged' => number_format($subtotal, 2, '.', ''),
                    'status' => 'pending_payment',
                    'marketing_opt_in' => !empty($input['marketing']) ? 1 : 0,
                ]
            );
            $orderId = (int) $pdo->lastInsertId();

            foreach ($items as $item) {
                Database::run(
                    'INSERT INTO order_items (order_id, variant_id, product_name, variant_label, unit_price, qty, line_total)
                     VALUES (:order_id, :variant_id, :product_name, :variant_label, :unit_price, :qty, :line_total)',
                    [
                        'order_id' => $orderId,
                        'variant_id' => $item['variant_id'],
                        'product_name' => $item['product_name'],
                        'variant_label' => $item['variant_label'],
                        'unit_price' => number_format($item['unit_price'], 2, '.', ''),
                        'qty' => $item['qty'],
                        'line_total' => number_format($item['line_total'], 2, '.', ''),
                    ]
                );
            }

            Database::run(
                'INSERT INTO order_status_history (order_id, from_status, to_status, note) VALUES (:order_id, NULL, :to_status, :note)',
                ['order_id' => $orderId, 'to_status' => 'pending_payment', 'note' => 'Order created at checkout']
            );

            Database::run(
                'INSERT INTO payments (order_id, provider, reference, amount_pesewas, currency, status)
                 VALUES (:order_id, :provider, :reference, :amount_pesewas, :currency, :status)',
                [
                    'order_id' => $orderId,
                    'provider' => 'paystack',
                    'reference' => $paymentRef,
                    'amount_pesewas' => $amountPesewas,
                    'currency' => 'GHS',
                    'status' => 'initiated',
                ]
            );

            if (!empty($input['marketing'])) {
                Database::run(
                    'INSERT INTO subscribers (email, name, source) VALUES (:email, :name, :source)
                     ON DUPLICATE KEY UPDATE name = VALUES(name), unsubscribed_at = NULL',
                    ['email' => $input['email'], 'name' => $input['customer_name'], 'source' => 'checkout']
                );
            }

            $pdo->commit();
            return [
                'ok' => true,
                'order_id' => $orderId,
                'public_ref' => $publicRef,
                'access_token' => $accessToken,
                'payment_ref' => $paymentRef,
                'amount_pesewas' => $amountPesewas,
            ];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Finalise a Paystack payment inside a single database transaction:
     * replay protection, exact amount/currency check, FEFO stock batch deduction, and status update.
     *
     * @return array{ok: bool, already_processed?: bool, error?: string, order?: array<string, mixed>, items?: array<int, array<string, mixed>>}
     */
    public static function markPaidFromPaystack(string $reference, array $paystackData, ?string $webhookEventKey = null): array
    {
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            if ($webhookEventKey !== null) {
                try {
                    Database::run(
                        'INSERT INTO webhook_events (event_key, event_type) VALUES (:key, :type)',
                        ['key' => mb_substr($webhookEventKey, 0, 120), 'type' => 'charge.success']
                    );
                } catch (PDOException $e) {
                    if ($e->getCode() === '23000') {
                        $pdo->rollBack();
                        return ['ok' => true, 'already_processed' => true];
                    }
                    throw $e;
                }
            }

            $payment = Database::one('SELECT * FROM payments WHERE reference = :ref FOR UPDATE', ['ref' => $reference]);
            if ($payment === null) {
                $pdo->rollBack();
                return ['ok' => false, 'error' => 'Payment reference not found.'];
            }

            $order = Database::one('SELECT * FROM orders WHERE id = :id FOR UPDATE', ['id' => (int) $payment['order_id']]);
            if ($order === null) {
                $pdo->rollBack();
                return ['ok' => false, 'error' => 'Order not found.'];
            }

            // Idempotent / replay guard: an already-paid order never deducts stock or emails twice
            if ($payment['status'] === 'success' || $order['status'] !== 'pending_payment') {
                $pdo->commit();
                if ($order['status'] === 'cancelled' && $payment['status'] === 'success') { // paid, then cancelled for lack of stock
                    return [
                        'ok' => false,
                        'paid_but_short' => true,
                        'order' => $order,
                        'items' => self::items((int) $order['id']),
                        'error' => 'This order was cancelled because an item sold out, and your payment will be refunded in full. Reference: ' . $order['public_ref'] . '.',
                    ];
                }
                return [
                    'ok' => true,
                    'already_processed' => true,
                    'order' => $order,
                    'items' => self::items((int) $order['id']),
                ];
            }

            $status = strtolower((string) ($paystackData['status'] ?? ''));
            $currency = strtoupper((string) ($paystackData['currency'] ?? ''));
            $paidPesewas = (int) ($paystackData['amount'] ?? 0);
            $expectedPesewas = (int) $payment['amount_pesewas'];

            if ($status !== 'success') {
                $mapped = in_array($status, ['failed', 'abandoned'], true) ? $status : 'failed';
                Database::run(
                    'UPDATE payments SET status = :status, raw_response = :raw WHERE id = :id',
                    ['status' => $mapped, 'raw' => self::safeRawPayload($paystackData), 'id' => (int) $payment['id']]
                );
                $pdo->commit();
                return ['ok' => false, 'error' => 'Payment was not completed.'];
            }

            if ($currency !== 'GHS' || $paidPesewas !== $expectedPesewas) {
                Database::run(
                    'UPDATE payments SET status = :status, raw_response = :raw WHERE id = :id',
                    ['status' => 'failed', 'raw' => self::safeRawPayload($paystackData), 'id' => (int) $payment['id']]
                );
                $pdo->commit();
                error_log('Paystack amount/currency mismatch for ' . $reference . ': expected ' . $expectedPesewas . ' GHS, got ' . $paidPesewas . ' ' . $currency);
                return ['ok' => false, 'error' => 'Payment amount or currency did not match the order total.'];
            }

            // 1) Lock every unexpired batch for every item and check that ALL of them are in stock,
            //    before changing anything. Checking first means a shortage never leaves half the stock deducted.
            $items = self::items((int) $order['id']);
            $batchesByItem = [];
            $short = false;
            foreach ($items as $i => $item) {
                $batchesByItem[$i] = Database::all(
                    'SELECT id, qty_remaining FROM stock_batches
                      WHERE variant_id = :vid AND qty_remaining > 0
                        AND (expiry_date IS NULL OR expiry_date >= CURRENT_DATE)
                      ORDER BY (expiry_date IS NULL) ASC, expiry_date ASC, id ASC
                      FOR UPDATE',
                    ['vid' => (int) $item['variant_id']]
                );
                $available = array_sum(array_map(static fn ($b) => (int) $b['qty_remaining'], $batchesByItem[$i]));
                if ($available < (int) $item['qty']) {
                    $short = true;
                }
            }

            $channel = mb_substr((string) ($paystackData['channel'] ?? ''), 0, 30) ?: null;

            // 2) The customer HAS paid, but something sold out in the meantime. I record the payment as real,
            //    cancel the order so nothing is packed, and tell the caller so the owner is emailed to refund.
            if ($short) {
                Database::run(
                    'UPDATE payments SET status = :status, channel = :channel, paid_at = NOW(), raw_response = :raw WHERE id = :id',
                    ['status' => 'success', 'channel' => $channel, 'raw' => self::safeRawPayload($paystackData), 'id' => (int) $payment['id']]
                );
                Database::run("UPDATE orders SET status = 'cancelled' WHERE id = :id", ['id' => (int) $order['id']]);
                Database::run(
                    "INSERT INTO order_status_history (order_id, from_status, to_status, note)
                     VALUES (:oid, 'pending_payment', 'cancelled', :note)",
                    ['oid' => (int) $order['id'], 'note' => 'Paid, but an item sold out before payment finished. Refund needed.']
                );
                $freshOrder = Database::one('SELECT * FROM orders WHERE id = :id', ['id' => (int) $order['id']]);
                $pdo->commit();
                error_log('Paid order ' . $order['public_ref'] . ' cancelled: stock ran out before payment finished. Refund needed.');
                return [
                    'ok' => false,
                    'paid_but_short' => true,
                    'order' => $freshOrder ?? $order,
                    'items' => $items,
                    'error' => 'Your payment went through, but an item sold out just before it finished. We will refund you in full. '
                        . 'Your reference is ' . $order['public_ref'] . '. Message us on WhatsApp if you have any questions.',
                ];
            }

            // 3) Everything is in stock: take it from the batches that expire first (FEFO).
            foreach ($items as $i => $item) {
                $remainingToTake = (int) $item['qty'];
                foreach ($batchesByItem[$i] as $batch) {
                    if ($remainingToTake <= 0) {
                        break;
                    }
                    $take = min($remainingToTake, (int) $batch['qty_remaining']);
                    Database::run(
                        'UPDATE stock_batches SET qty_remaining = qty_remaining - :take WHERE id = :bid',
                        ['take' => $take, 'bid' => (int) $batch['id']]
                    );
                    Database::run(
                        'INSERT INTO stock_movements (variant_id, batch_id, delta, reason, order_id)
                         VALUES (:vid, :bid, :delta, :reason, :oid)',
                        [
                            'vid' => (int) $item['variant_id'],
                            'bid' => (int) $batch['id'],
                            'delta' => -$take,
                            'reason' => 'sale',
                            'oid' => (int) $order['id'],
                        ]
                    );
                    $remainingToTake -= $take;
                }
            }
            Database::run(
                'UPDATE payments SET status = :status, channel = :channel, paid_at = NOW(), raw_response = :raw WHERE id = :id',
                [
                    'status' => 'success',
                    'channel' => $channel,
                    'raw' => self::safeRawPayload($paystackData),
                    'id' => (int) $payment['id'],
                ]
            );
            Database::run('UPDATE orders SET status = :status WHERE id = :id', ['status' => 'paid', 'id' => (int) $order['id']]);
            Database::run(
                'INSERT INTO order_status_history (order_id, from_status, to_status, note)
                 VALUES (:oid, :from_status, :to_status, :note)',
                [
                    'oid' => (int) $order['id'],
                    'from_status' => 'pending_payment',
                    'to_status' => 'paid',
                    'note' => 'Payment verified via Paystack' . ($channel ? ' (' . $channel . ')' : ''),
                ]
            );

            $freshOrder = Database::one('SELECT * FROM orders WHERE id = :id', ['id' => (int) $order['id']]);
            $pdo->commit();
            return [
                'ok' => true,
                'already_processed' => false,
                'order' => $freshOrder ?? $order,
                'items' => $items,
            ];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * The secret part of a guest's tracking link. It is an HMAC of the order reference with APP_KEY,
     * so the server can rebuild it for any email (even from the webhook), but nobody without APP_KEY can guess it.
     * Only its SHA-256 hash is stored in the orders table.
     */
    public static function trackingToken(string $publicRef): string
    {
        $key = self::appKey();
        if ($key === null) {
            throw new RuntimeException('Set APP_KEY in .env (64 random hex characters) before taking orders.');
        }
        return hash_hmac('sha256', 'order-tracking|' . $publicRef, $key);
    }

    /** APP_KEY from .env, or null when it is missing or too short to be safe. */
    public static function appKey(): ?string
    {
        $key = trim((string) env('APP_KEY', ''));
        return strlen($key) >= 32 ? $key : null;
    }

    /** The full tracking link for emails. It must use APP_URL on a live site (see trusted_url). */
    public static function trackingUrl(array $order): string
    {
        $ref = (string) $order['public_ref'];
        return trusted_url('order/' . $ref . '?token=' . self::trackingToken($ref));
    }

    /** Guest tracking lookup: requires both the order reference and the unhashed secret tracking token. */
    public static function findByRefAndToken(string $publicRef, string $rawToken): ?array
    {
        if (!preg_match('/^PG-[A-Z0-9]{7}$/', $publicRef) || !preg_match('/^[a-f0-9]{64}$/', $rawToken)) {
            return null;
        }
        return Database::one(
            'SELECT * FROM orders WHERE public_ref = :ref AND access_token_hash = :hash',
            ['ref' => $publicRef, 'hash' => hash('sha256', $rawToken)]
        );
    }

    /** Logged-in customer lookup: enforces own-data-only access via customer_id. */
    public static function findForCustomer(string $publicRef, int $customerId): ?array
    {
        if (!preg_match('/^PG-[A-Z0-9]{7}$/', $publicRef) || $customerId < 1) {
            return null;
        }
        return Database::one(
            'SELECT * FROM orders WHERE public_ref = :ref AND customer_id = :cid',
            ['ref' => $publicRef, 'cid' => $customerId]
        );
    }

    public static function findPaymentByReference(string $reference): ?array
    {
        return Database::one('SELECT * FROM payments WHERE reference = :ref', ['ref' => $reference]);
    }

    public static function items(int $orderId): array
    {
        return Database::all(
            'SELECT variant_id, product_name, variant_label, unit_price, qty, line_total FROM order_items WHERE order_id = :oid ORDER BY id',
            ['oid' => $orderId]
        );
    }

    public static function history(int $orderId): array
    {
        return Database::all(
            'SELECT to_status, note, created_at FROM order_status_history WHERE order_id = :oid ORDER BY created_at, id',
            ['oid' => $orderId]
        );
    }

    public static function latestReturnRequest(int $orderId): ?array
    {
        return Database::one(
            'SELECT * FROM return_requests WHERE order_id = :oid ORDER BY id DESC LIMIT 1',
            ['oid' => $orderId]
        );
    }

       /**
     * When the 48-hour return window starts, or null if it has not started yet.
     * Courier orders: when the order was dispatched. Pickup orders: when the customer collected it
     * (the owner clicks "Mark collected", which sets delivered_at).
     */
    public static function returnWindowStart(array $order): ?int
    {
        if ($order['fulfilment_method'] === 'pickup') {
            $start = $order['status'] === 'delivered' ? ($order['delivered_at'] ?? null) : null;
        } else {
            $start = in_array($order['status'], ['dispatched', 'delivered'], true) ? ($order['dispatched_at'] ?? null) : null;
        }
        $time = $start ? strtotime((string) $start) : false;
        return $time === false ? null : $time;
    }

    /** Eligible inside the 48-hour window, and only when no request exists yet. */
    public static function canRequestReturn(array $order): bool
    {
        $start = self::returnWindowStart($order);
        if ($start === null || (time() - $start) > 48 * 3600) {
            return false;
        }
        return self::latestReturnRequest((int) $order['id']) === null;
    }

    public static function createReturnRequest(int $orderId, string $type, string $reason): int
    {
        Database::run(
            "INSERT INTO return_requests (order_id, type, reason, status) VALUES (:oid, :type, :reason, 'requested')",
            ['oid' => $orderId, 'type' => $type, 'reason' => $reason]
        );
        return (int) Database::pdo()->lastInsertId();
    }

    private static function generatePublicRef(): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $suffix = '';
            for ($i = 0; $i < 7; $i++) {
                $suffix .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
            $ref = 'PG-' . $suffix;
            $exists = Database::one('SELECT id FROM orders WHERE public_ref = :ref', ['ref' => $ref]);
            if ($exists === null) {
                return $ref;
            }
        }
        throw new RuntimeException('Could not generate a unique order reference.');
    }

    private static function safeRawPayload(array $data): string
    {
        $subset = [
            'id' => $data['id'] ?? null,
            'reference' => $data['reference'] ?? null,
            'status' => $data['status'] ?? null,
            'amount' => $data['amount'] ?? null,
            'currency' => $data['currency'] ?? null,
            'channel' => $data['channel'] ?? null,
            'paid_at' => $data['paid_at'] ?? null,
        ];
        return json_encode($subset, JSON_UNESCAPED_SLASHES) ?: '{}';
    }
}

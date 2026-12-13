<?php
/*
 * AI Contribution: 40%
 * Independent Contribution: 60%
 *
 * AI-assisted sections:
 * - Request handling, input checks and access control for each page.
 *
 * Independently developed:
 * - Built on the weekly lab outline code and refactored into this MVC structure.
 * - Business rules (delivery paid to courier, 48-hour return window from pickup).
 * - Integration testing of every route in the browser and fixing issues found.
 */
declare(strict_types=1);

/*
 * CheckoutController.php: guest and account checkout, Paystack redirect + callback + webhook,
 * and order confirmation / tracking (enforcing own-data-only or secret token access).
 */
final class CheckoutController
{
    public function show(): void
    {
        $lines = Bag::sync()['lines'];
        if (!$lines) {
            flash('Your bag is empty. Add a product before checking out.', 'info');
            redirect('cart');
        }

        $customer = Auth::customer();
        $values = [
            'customer_name' => $customer['name'] ?? '',
            'email' => $customer['email'] ?? '',
            'phone' => $customer['phone'] ?? '',
            'fulfilment_method' => 'delivery',
            'region' => 'Greater Accra',
            'city' => '',
            'address_line' => '',
            'digital_address' => '',
            'notes' => '',
            'privacy' => false,
            'marketing' => false,
        ];

        $this->renderCheckout($lines, $values, []);
    }

    public function place(): void
    {
        if (!RateLimit::allow('checkout', 10, 300)) {
            flash('Too many checkout attempts. Please wait a few minutes and try again.', 'error');
            redirect('checkout');
        }

        $sync = Bag::sync();
        $lines = $sync['lines'];
        if (!$lines) {
            flash('Your bag is empty or its items went out of stock.', 'error');
            redirect('cart');
        }

        $fulfilment = post('fulfilment_method');
        if (!in_array($fulfilment, ['delivery', 'pickup'], true)) {
            $fulfilment = 'delivery';
        }

        $values = [
            'customer_name' => Validator::cleanName(post('customer_name')),
            'email' => Validator::cleanEmail(post('email')),
            'phone' => Validator::cleanText(post('phone'), 30),
            'fulfilment_method' => $fulfilment,
            'region' => Validator::cleanText(post('region'), 60),
            'city' => Validator::cleanText(post('city'), 80),
            'address_line' => Validator::cleanText(post('address_line'), 255),
            'digital_address' => strtoupper(Validator::cleanText(post('digital_address'), 20)),
            'notes' => Validator::cleanText(post('notes'), 500),
            'privacy' => !empty($_POST['privacy']),
            'marketing' => !empty($_POST['marketing']),
        ];

        $errors = [
            'customer_name' => Validator::name($values['customer_name']),
            'email' => Validator::email($values['email']),
            'phone' => Validator::phoneRequired($values['phone']),
            'privacy' => $values['privacy'] ? null : 'Please accept the Privacy Notice and Delivery & Returns Policy.',
        ];

        if ($fulfilment === 'delivery') {
            if (!in_array($values['region'], Order::GHANA_REGIONS, true)) {
                $errors['region'] = 'Select a valid region in Ghana.';
            }
            $errors['city'] = Validator::requiredText($values['city'], 'your city or town', 2, 80);
            $errors['address_line'] = Validator::requiredText($values['address_line'], 'your street address or landmark', 4, 255);
            if ($values['digital_address'] !== '' && !preg_match('/^[A-Z]{2}-\d{3,4}-\d{4}$/', $values['digital_address'])) {
                $errors['digital_address'] = 'Enter a GhanaPost GPS code like GA-183-8164, or leave it blank.';
            }
        }

        $errors = array_filter($errors);
        if ($errors) {
            $this->renderCheckout($lines, $values, $errors);
            return;
        }

        if (Order::appKey() === null) {                      // env check: tracking links cannot be made safely without APP_KEY
            error_log('Checkout blocked: APP_KEY is missing or shorter than 32 characters in .env');
            $this->renderCheckout($lines, $values, [], 'Checkout is not available right now. Please message us on WhatsApp to order.');
            return;
        }

        if (!Paystack::isConfigured()) {
            $this->renderCheckout(
                $lines,
                $values,
                [],
                'Online payment is not configured yet. Set PAYSTACK_SECRET_KEY in .env to enable MoMo and card checkout.'
            );
            return;
        }

        $customer = Auth::customer();
        $created = Order::createPending($values, Bag::raw(), $customer ? (int) $customer['id'] : null);
        if (!$created['ok']) {
            flash($created['error'] ?? 'Could not create your order.', 'error');
            redirect('cart');
        }

        if (!isset($_SESSION['_pending_orders']) || !is_array($_SESSION['_pending_orders'])) {
            $_SESSION['_pending_orders'] = [];
        }
        $_SESSION['_pending_orders'][$created['payment_ref']] = [
            'public_ref' => $created['public_ref'],
            'access_token' => $created['access_token'],
        ];
        if (count($_SESSION['_pending_orders']) > 10) {
            $_SESSION['_pending_orders'] = array_slice($_SESSION['_pending_orders'], -10, null, true);
        }

        $init = Paystack::initialize(
            $values['email'],
            (int) $created['amount_pesewas'],
            (string) $created['payment_ref'],
            url('payment/callback'),
            [
                'order_ref' => $created['public_ref'],
                'fulfilment_method' => $fulfilment,
            ]
        );

        if (!$init['ok']) {
            $this->renderCheckout($lines, $values, [], $init['error'] ?? 'Could not start Paystack payment.');
            return;
        }

        header('Location: ' . $init['authorization_url']);
        exit;
    }

    public function callback(): void
    {
        $reference = trim((string) ($_GET['reference'] ?? $_GET['trxref'] ?? ''));
        if (!preg_match('/^[A-Za-z0-9_-]{8,80}$/', $reference)) {
            flash('Invalid payment reference returned by Paystack.', 'error');
            redirect('cart');
        }

        $verified = Paystack::verify($reference);
        if (!$verified['ok']) {
            flash($verified['error'] ?? 'Could not verify your payment with Paystack.', 'error');
            redirect('cart');
        }

        $result = Order::markPaidFromPaystack($reference, $verified['data']);
        if (!empty($result['paid_but_short'])) {
            $this->sendRefundNeededOnce($result['order'], $result['items'] ?? []);
            unset($_SESSION['_pending_orders'][$reference]);
            $_SESSION['cart'] = [];                          // the bag is cleared; the stock check would remove the sold-out item anyway
            flash($result['error'], 'error');
            redirect('cart');
        }
        if (!$result['ok']) {
            flash($result['error'] ?? 'Your payment could not be confirmed.', 'error');
            redirect('cart');
        }

        $order = $result['order'];
        $items = $result['items'] ?? Order::items((int) $order['id']);
        $pending = $_SESSION['_pending_orders'][$reference] ?? null;
        $rawToken = is_array($pending) ? (string) ($pending['access_token'] ?? '') : ''; // kept, so a refresh of this page still finds the order

        if (empty($result['already_processed'])) {
            $_SESSION['cart'] = [];
            unset($_SESSION['_bag_notices']);
        }

        $this->sendOrderEmailsOnce($order, $items);

        flash('Payment confirmed! Thank you for your order.');
        $target = 'order/' . $order['public_ref'] . ($rawToken !== '' ? '?token=' . rawurlencode($rawToken) : '');
        redirect($target);
    }

    public function webhook(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        $rawBody = file_get_contents('php://input');
        if (!is_string($rawBody) || $rawBody === '') {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Empty payload']);
            return;
        }

        $signature = $_SERVER['HTTP_X_PAYSTACK_SIGNATURE'] ?? null;
        if (!Paystack::validWebhookSignature($rawBody, is_string($signature) ? $signature : null)) {
            http_response_code(401);
            echo json_encode(['ok' => false, 'error' => 'Invalid signature']);
            return;
        }

        $payload = json_decode($rawBody, true);
        if (!is_array($payload)) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Invalid JSON']);
            return;
        }

        $event = (string) ($payload['event'] ?? '');
        $data = $payload['data'] ?? null;
        if ($event !== 'charge.success' || !is_array($data)) {
            http_response_code(200);
            echo json_encode(['ok' => true, 'ignored' => true]);
            return;
        }

        $reference = trim((string) ($data['reference'] ?? ''));
        if (!preg_match('/^[A-Za-z0-9_-]{8,80}$/', $reference)) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Invalid reference']);
            return;
        }

        $verify = Paystack::verify($reference);
        if (!$verify['ok']) {
            http_response_code(502);
            echo json_encode(['ok' => false, 'error' => 'Verification failed']);
            return;
        }

        $eventKey = 'paystack:' . $event . ':' . $reference;
        $result = Order::markPaidFromPaystack($reference, $verify['data'], $eventKey);
        if (!empty($result['paid_but_short'])) {
            $this->sendRefundNeededOnce($result['order'], $result['items'] ?? []);
        } elseif ($result['ok'] && !empty($result['order'])) {
            $order = $result['order'];
            $items = $result['items'] ?? Order::items((int) $order['id']);
            $this->sendOrderEmailsOnce($order, $items); // safe to call again: it checks email_log first
        }

        http_response_code(200);
        echo json_encode(['ok' => true]);
    }

    public function order(string $publicRef): void
    {
        $publicRef = strtoupper($publicRef);
        $token = query('token');
        $customer = Auth::customer();

        $order = null;
        if ($token !== '') {
            $order = Order::findByRefAndToken($publicRef, $token);
        } elseif ($customer !== null) {
            $order = Order::findForCustomer($publicRef, (int) $customer['id']);
        }

        if ($order === null) {
            abort(404, 'Order not found', 'We could not find that order, or your tracking link is missing.');
        }

        $trackingUrl = $token !== '' ? url('order/' . $order['public_ref'] . '?token=' . rawurlencode($token)) : null;

        render_private('order', [
            'order' => $order,
            'items' => Order::items((int) $order['id']),
            'history' => Order::history((int) $order['id']),
            'returnRequest' => Order::latestReturnRequest((int) $order['id']),
            'canReturn' => Order::canRequestReturn($order),
            'token' => $token,
            'trackingUrl' => $trackingUrl,
        ], 'Order ' . $order['public_ref']);
    }

    public function requestReturn(string $publicRef): void
    {
        if (!RateLimit::allow('return_request', 5, 300)) {
            flash('Too many return requests. Please wait a few minutes and try again.', 'error');
            redirect('order/' . strtoupper($publicRef));
        }

        $publicRef = strtoupper($publicRef);
        $token = post('token');
        $customer = Auth::customer();

        $order = null;
        if ($token !== '') {
            $order = Order::findByRefAndToken($publicRef, $token);
        } elseif ($customer !== null) {
            $order = Order::findForCustomer($publicRef, (int) $customer['id']);
        }
        if ($order === null) {
            abort(403, 'Access denied', 'You do not have permission to request a return for this order.');
        }

        $back = 'order/' . $order['public_ref'] . ($token !== '' ? '?token=' . rawurlencode($token) : '');
                // One request per order. If one exists, I say so clearly instead of the general "not eligible" message.
        if (Order::latestReturnRequest((int) $order['id']) !== null) {
            flash('You have already sent a request for this order. Its status is shown below.', 'info');
            redirect($back);
        }
        if (!Order::canRequestReturn($order)) {
            flash('This order is not eligible for a new return or exchange request (the 48-hour window has closed or not started yet)).', 'error');
            redirect($back);
        }

        $type = in_array(post('type'), ['return', 'exchange'], true) ? post('type') : '';
        $reason = Validator::cleanText(post('reason'), 500);
        if ($type === '') {
            flash('Choose whether you are requesting a return or an exchange.', 'error');
            redirect($back);
        }
        $err = Validator::requiredText($reason, 'the reason for your request', 10, 500);
        if ($err !== null) {
            flash($err, 'error');
            redirect($back);
        }

        Order::createReturnRequest((int) $order['id'], $type, $reason);

        Mailer::send((string) $order['email'], (string) $order['customer_name'], 'return_requested', [
            'order' => $order,
            'type' => $type,
            'reason' => $reason,
        ], (int) $order['id']);

        $ownerEmail = trim((string) env('OWNER_EMAIL', ''));
        if ($ownerEmail !== '' && filter_var($ownerEmail, FILTER_VALIDATE_EMAIL)) {
            Mailer::send($ownerEmail, 'Pamfet Glow Owner', 'owner_return_request', [
                'order' => $order,
                'type' => $type,
                'reason' => $reason,
            ], (int) $order['id']);
        }

        flash('Your ' . $type . ' request has been submitted for owner review.');
        redirect($back);
    }

    private function renderCheckout(array $lines, array $values, array $errors, ?string $error = null): void
    {
        render_private('checkout', [
            'lines' => $lines,
            'subtotal' => Bag::subtotal($lines),
            'values' => $values,
            'errors' => $errors,
            'error' => $error,
            'regions' => Order::GHANA_REGIONS,
            'customer' => Auth::customer(),
        ], 'Checkout');
    }

    /**
     * The confirmation goes out once, whichever arrives first: the customer's return from Paystack or the webhook.
     * The tracking link is rebuilt from APP_KEY, so it is always included, even when the webhook sends the email.
     */
    private function sendOrderEmailsOnce(array $order, array $items): void
    {
        if (($order['status'] ?? '') === 'pending_payment' || ($order['status'] ?? '') === 'cancelled') {
            return;                                          // never confirm an order that is not paid
        }
        $trackingUrl = safely(static fn () => Order::trackingUrl($order), null);
        $alreadySent = safely(static fn () => Database::one(
            "SELECT id FROM email_log WHERE order_id = :oid AND template = 'order_confirmation' AND status IN ('sent', 'logged') LIMIT 1",
            ['oid' => (int) $order['id']]
        ), null);
        if ($alreadySent !== null) {
            return;
        }

        Mailer::send((string) $order['email'], (string) $order['customer_name'], 'order_confirmation', [
            'order' => $order,
            'items' => $items,
            'trackingUrl' => $trackingUrl,
        ], (int) $order['id']);

        $ownerEmail = trim((string) env('OWNER_EMAIL', ''));
        if ($ownerEmail !== '' && filter_var($ownerEmail, FILTER_VALIDATE_EMAIL)) {
            Mailer::send($ownerEmail, 'Pamfet Glow Owner', 'owner_new_order', [
                'order' => $order,
                'items' => $items,
            ], (int) $order['id']);
        }
    }

    /** Paid, but stock ran out: the owner must refund. Sent once per order. */
    private function sendRefundNeededOnce(array $order, array $items): void
    {
        $alreadySent = safely(static fn () => Database::one(
            "SELECT id FROM email_log WHERE order_id = :oid AND template = 'owner_refund_needed' AND status IN ('sent', 'logged') LIMIT 1",
            ['oid' => (int) $order['id']]
        ), null);
        if ($alreadySent !== null) {
            return;
        }
        $ownerEmail = trim((string) env('OWNER_EMAIL', ''));
        if ($ownerEmail !== '' && filter_var($ownerEmail, FILTER_VALIDATE_EMAIL)) {
            Mailer::send($ownerEmail, 'Pamfet Glow Owner', 'owner_refund_needed', ['order' => $order, 'items' => $items], (int) $order['id']);
        }
    }
}

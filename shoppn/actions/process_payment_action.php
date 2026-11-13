<?php
require_once __DIR__ . '/../core/core.php';
require_once __DIR__ . '/../core/paystack_cred.php';
require_once __DIR__ . '/../controllers/CartController.php';

// An order needs a customer id, so only logged-in customers get past here.
require_login();

// Small helper: store a message, then go to the failure page.
function payment_fail($message) {
    $_SESSION['error'] = $message;
    redirect(BASE_URL . '/views/payment_failed.php');
}

// 1. Read the reference. Anyone can type any value here, so check its shape
//    before it goes into a web address. Paystack references are letters,
//    numbers, and - . = only.
$ref = isset($_GET['ref']) ? trim($_GET['ref']) : '';
if ($ref === '' || strlen($ref) > 100 || !preg_match('/^[A-Za-z0-9.=-]+$/', $ref)) {
    payment_fail('Invalid payment reference.');
}

// 2. Ask Paystack directly, server to server, whether this payment really
//    happened. The browser's "success" message is never trusted on its own.
$ch = curl_init('https://api.paystack.co/transaction/verify/' . rawurlencode($ref));
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true, // give us the reply as a string
    CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . PAYSTACK_SECRET_KEY],
    CURLOPT_TIMEOUT => 20
]);
$body = curl_exec($ch);

if ($body === false) {
    error_log('Paystack verify failed: ' . curl_error($ch));
    payment_fail('Could not reach Paystack to confirm your payment. Please try again.');
}

$result = json_decode($body, true);
if (!is_array($result)) {
    payment_fail('Could not read the reply from Paystack.');
}
$data = $result['data'] ?? [];

// 3. Is it really paid? The top-level "status" only says the API CALL worked.
//    The payment's own status is data.status.
$paid = (($result['status'] ?? false) === true) && (($data['status'] ?? '') === 'success');
if (!$paid) {
    payment_fail('Payment was not successful.');
}

// 4. Does the amount match THIS cart? Paystack amounts are in pesewas
//    (cedis x 100). round() avoids floating-point errors like 1998.9999.
$ip = get_ip();
$cartController = new CartController();
$total = $cartController->getCartTotal($ip);
$expected = (int) round($total * 100);

if ($expected <= 0) {
    payment_fail('Your cart is empty.');
}

if ((int)($data['amount'] ?? 0) !== $expected || ($data['currency'] ?? '') !== 'GHS') {
    // The customer may have really paid, so log the reference for follow-up.
    error_log("Paystack amount mismatch for reference $ref");
    payment_fail('The amount paid does not match your cart total.');
}

// 5. All checks passed, so record the order.
$orderId = $cartController->processPayment($_SESSION['customer_id'], $ip, $ref, $total);

if ($orderId) {
    redirect(BASE_URL . '/views/payment_success.php?order_id=' . (int)$orderId);
}

error_log("Paid but order not saved. Reference: $ref");
payment_fail('Your payment went through, but we could not save the order. Please keep this reference: ' . $ref);
?>
<?php
require_once __DIR__ . '/../core/core.php';
require_once __DIR__ . '/../core/paystack_cred.php';
require_once __DIR__ . '/../controllers/CartController.php';

require_login();

$cartController = new CartController();
$items = $cartController->getCartItems(get_ip());
$total = $cartController->getCartTotal(get_ip());

// Nothing to pay for.
if (empty($items)) {
    $_SESSION['error'] = 'Your cart is empty.';
    redirect(BASE_URL . '/views/cart.php');
}

// Paystack wants whole pesewas, so cedis x 100, rounded to a whole number.
$amountPesewas = (int) round($total * 100);

require_once __DIR__ . '/layout/header.php';
?>

<main>
    <?php require_once __DIR__ . '/layout/messages.php'; ?>
    <h1>Payment</h1>

    <table>
        <thead>
            <tr><th>Product</th><th>Qty</th><th>Unit Price</th><th>Subtotal</th></tr>
        </thead>
        <tbody>
            <?php foreach ($items as $item): ?>
                <tr>
                    <td><?php echo htmlspecialchars($item['product_title']); ?></td>
                    <td><?php echo (int)$item['qty']; ?></td>
                    <td>GH&#8373; <?php echo number_format($item['product_price'], 2); ?></td>
                    <td>GH&#8373; <?php echo number_format($item['qty'] * $item['product_price'], 2); ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
        <tfoot>
            <tr>
                <td colspan="3">Total</td>
                <td>GH&#8373; <?php echo number_format($total, 2); ?></td>
            </tr>
        </tfoot>
    </table>

    <p class="pay-actions">
        <button type="button" class="button-link" onclick="payWithPaystack()">Pay with Paystack</button>
        <a href="<?php echo BASE_URL; ?>/views/cart.php">Back to Cart</a>
    </p>
</main>

<!-- Paystack's popup script, version 1. -->
<script src="https://js.paystack.co/v1/inline.js"></script>
<script>
function payWithPaystack() {
    var handler = PaystackPop.setup({
        // json_encode() prints each PHP value as a safe JavaScript string.
        // (htmlspecialchars is for HTML, not for use inside JavaScript.)
        key: <?php echo json_encode(PAYSTACK_PUBLIC_KEY); ?>,
        email: <?php echo json_encode($_SESSION['customer_email']); ?>,
        amount: <?php echo $amountPesewas; ?>,
        currency: 'GHS',

        // Version 1 names: "callback" runs after payment, "onClose" when the popup is closed.
        callback: function (response) {
            // Full address with BASE_URL, because this page is in views/.
            window.location = <?php echo json_encode(BASE_URL . '/actions/process_payment_action.php'); ?>
                + '?ref=' + encodeURIComponent(response.reference);
        },
        onClose: function () {
            alert('Payment cancelled.');
        }
    });
    handler.openIframe();
}
</script>

<?php require_once __DIR__ . '/layout/footer.php'; ?>
<?php
require_once __DIR__ . '/../core/core.php';
require_once __DIR__ . '/../controllers/CartController.php';

require_login();

$orderId = isset($_GET['order_id']) ? intval($_GET['order_id']) : 0;
if ($orderId <= 0) {
    redirect(BASE_URL . '/index.php');
}

$cartController = new CartController();
$rows = $cartController->getOrderById($orderId);

// The order must exist AND belong to the logged-in customer. Without the
// second check, anyone could read other people's invoices by changing the
// number in the address bar.
if (empty($rows) || (int)$rows[0]['customer_id'] !== (int)$_SESSION['customer_id']) {
    redirect(BASE_URL . '/index.php');
}

$order = $rows[0]; // the order details are the same on every row
$total = 0;
foreach ($rows as $row) {
    $total += $row['qty'] * $row['product_price'];
}

require_once __DIR__ . '/layout/header.php';
?>

<main>
    <h1>Payment Successful</h1>
    <p>Thank you for your order.</p>

    <p><strong>Invoice number:</strong> <?php echo (int)$order['invoice_no']; ?></p>
    <p><strong>Order number:</strong> <?php echo (int)$order['order_id']; ?></p>
    <p><strong>Date:</strong> <?php echo htmlspecialchars($order['order_date']); ?></p>
    <p><strong>Status:</strong> <?php echo htmlspecialchars($order['order_status']); ?></p>

    <table>
        <thead>
            <tr><th>Product</th><th>Qty</th><th>Unit Price</th><th>Subtotal</th></tr>
        </thead>
        <tbody>
            <?php foreach ($rows as $row): ?>
                <tr>
                    <td><?php echo htmlspecialchars($row['product_title']); ?></td>
                    <td><?php echo (int)$row['qty']; ?></td>
                    <td>GH&#8373; <?php echo number_format($row['product_price'], 2); ?></td>
                    <td>GH&#8373; <?php echo number_format($row['qty'] * $row['product_price'], 2); ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
        <tfoot>
            <tr>
                <td colspan="3">Total Paid</td>
                <td>GH&#8373; <?php echo number_format($total, 2); ?></td>
            </tr>
        </tfoot>
    </table>

    <p class="pay-actions">
        <a class="button-link" href="<?php echo BASE_URL; ?>/index.php">Continue Shopping</a>
    </p>
</main>

<?php require_once __DIR__ . '/layout/footer.php'; ?>
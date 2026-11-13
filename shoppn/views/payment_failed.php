<?php
require_once __DIR__ . '/../core/core.php';
require_once __DIR__ . '/layout/header.php';
?>

<main>
    <h1>Payment Failed</h1>
    <?php require_once __DIR__ . '/layout/messages.php'; ?>
    <p>Your order was not completed.</p>

    <p class="pay-actions">
        <a class="button-link" href="<?php echo BASE_URL; ?>/views/payment.php">Try Again</a>
        <a href="<?php echo BASE_URL; ?>/views/cart.php">Back to Cart</a>
    </p>
</main>

<?php require_once __DIR__ . '/layout/footer.php'; ?>
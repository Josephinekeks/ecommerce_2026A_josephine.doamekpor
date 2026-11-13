<?php
require_once __DIR__ . '/../core/core.php';

// Guests can shop, but an order needs a customer id, so checkout needs login.
require_login();

redirect(BASE_URL . '/views/payment.php');
?>
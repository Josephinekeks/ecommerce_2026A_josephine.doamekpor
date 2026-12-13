<?php
/*
 * AI Contribution: 40%
 * Independent Contribution: 60%
 *
 * AI-assisted sections:
 * - Page templates, forms and output escaping.
 *
 * Independently developed:
 * - Built on the weekly lab outline code and refactored into this MVC structure.
 * - Content and wording from the owner, branding (logo, flyers, photos).
 * - Later stages applied by hand, checking layouts on phone and desktop sizes.
 */
/* Bag page. Data from CartController::show(): $lines, $notices, $subtotal.
   Prices and quantities were read from the database in this request. */
$lines = $lines ?? [];
$notices = $notices ?? [];
$subtotal = $subtotal ?? 0;
?>
<section class="section">
  <div class="container">
    <h1 class="page-title">Your bag</h1>

    <?php foreach ($notices as $notice): ?>
      <p class="alert alert-info" role="status"><?= e($notice) ?></p>
    <?php endforeach; ?>

    <?php if (!$lines): ?>
      <p class="lede">Your bag is empty. Browse the shop and add products you like.</p>
      <p><a class="btn btn-primary" href="<?= e(url('shop')) ?>">Browse products</a></p>
    <?php else: ?>
      <ul class="bag-list">
        <?php foreach ($lines as $line):
          $image = product_image($line['image_path'] ?? null);
          $state = stock_state((int) $line['available_qty'], (int) $line['low_stock_threshold']);
          $qtyLabel = 'Quantity for ' . $line['product_name'] . ', ' . $line['label'];
          $qtyId = 'qty-' . (int) $line['id'];
        ?>
          <li class="bag-line">
            <a class="bag-thumb" href="<?= e(url('product/' . $line['slug'])) ?>">
              <?php if ($image): ?>
                <img src="<?= e($image) ?>" alt="" width="96" height="120">
              <?php else: ?>
                <span class="card-initial" aria-hidden="true"><?= e(mb_substr((string) $line['product_name'], 0, 1)) ?></span>
              <?php endif; ?>
            </a>
            <div class="bag-body">
              <p class="card-brand"><a href="<?= e(url('product/' . $line['slug'])) ?>"><?= e($line['product_name']) ?></a></p>
              <p class="bag-option"><?= e($line['label']) ?> · <?= e(money($line['price'])) ?> each</p>
              <p><span class="badge badge-<?= e($state['class']) ?>"><?= e($state['label']) ?></span></p>
              <div class="bag-actions">
                <form class="qty-form" method="post" action="<?= e(url('cart/update')) ?>">
                  <?= Csrf::field() ?>
                  <input type="hidden" name="variant_id" value="<?= (int) $line['id'] ?>">
                  <label for="<?= e($qtyId) ?>"><?= e($qtyLabel) ?></label>
                  <input id="<?= e($qtyId) ?>" name="qty" type="text" inputmode="numeric" pattern="[0-9]*"
                         required maxlength="2" minlength="1" autocomplete="off"
                         value="<?= (int) $line['qty'] ?>" data-max="<?= (int) $line['cap'] ?>">
                  <button class="btn btn-quiet" type="submit">Update</button>
                </form>
                <form method="post" action="<?= e(url('cart/remove')) ?>">
                  <?= Csrf::field() ?>
                  <input type="hidden" name="variant_id" value="<?= (int) $line['id'] ?>">
                  <button class="btn btn-quiet" type="submit">Remove</button>
                </form>
              </div>
              <p class="bag-line-total"><?= e(money($line['line_total'])) ?></p>
            </div>
          </li>
        <?php endforeach; ?>
      </ul>

      <p class="bag-total"><span>Product total</span> <strong><?= e(money($subtotal)) ?></strong></p>
      <p class="note">This total is the products only. A courier delivers the order and you pay the courier directly, so no courier fee is added here. Pickup in <?= e(business_location()) ?> has no courier fee either.</p>
      <div class="bag-summary-actions">
        <a class="btn btn-primary" href="<?= e(url('checkout')) ?>">Proceed to checkout</a>
        <a class="btn btn-quiet" href="<?= e(url('shop')) ?>">Continue shopping</a>
      </div>
    <?php endif; ?>
  </div>
</section>

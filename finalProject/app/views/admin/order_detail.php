<?php /*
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
 */ ?>
<?php /* Admin order detail & fulfilment actions. Data: $admin, $order, $items, $history, $payment. */ ?>
<section class="section">
  <div class="container">
    <p><a class="text-link" href="<?= e(url('admin/orders')) ?>">&larr; All orders</a></p>
    <h1 class="page-title">Order <?= e($order['public_ref']) ?></h1>

    <div class="checkout-grid">
      <div class="summary-card">
        <h2 class="small-title">Customer &amp; fulfilment</h2>
        <dl class="details">
          <dt>Status</dt><dd><strong><?= e(ucwords(str_replace('_', ' ', (string) $order['status']))) ?></strong></dd>
          <dt>Customer</dt><dd><?= e($order['customer_name']) ?></dd>
          <dt>Email</dt><dd><?= e($order['email']) ?></dd>
          <dt>Phone</dt><dd><?= e($order['phone']) ?></dd>
          <dt>Method</dt><dd><?= $order['fulfilment_method'] === 'delivery' ? 'Courier delivery (customer pays courier directly)' : 'Pickup in ' . e(business_location()) ?></dd>
          <?php if ($order['fulfilment_method'] === 'delivery'): ?>
            <dt>Address</dt><dd><?= e($order['address_line']) ?>, <?= e($order['city']) ?>, <?= e($order['region']) ?><?= $order['digital_address'] ? ' (' . e($order['digital_address']) . ')' : '' ?></dd>
          <?php endif; ?>
          <?php if (!empty($order['notes'])): ?>
            <dt>Notes</dt><dd><?= e($order['notes']) ?></dd>
          <?php endif; ?>
          <?php if (!empty($order['courier_name'])): ?>
            <dt>Courier</dt><dd><?= e($order['courier_name']) ?></dd>
          <?php endif; ?>
          <?php if (!empty($order['courier_tracking_ref'])): ?>
            <dt>Tracking ref</dt><dd><?= e($order['courier_tracking_ref']) ?></dd>
          <?php endif; ?>
        </dl>

        <h2 class="small-title section-gap">Items</h2>
        <ul class="summary-list">
          <?php foreach ($items as $item): ?>
            <li>
              <span><?= e($item['product_name']) ?> (<?= e($item['variant_label']) ?>) &times; <?= (int) $item['qty'] ?></span>
              <strong><?= e(money($item['line_total'])) ?></strong>
            </li>
          <?php endforeach; ?>
        </ul>
        <p class="bag-total"><span>Total paid online</span> <strong><?= e(money($order['total_charged'])) ?></strong></p>

        <?php if ($payment): ?>
          <p class="note">Paystack ref: <code><?= e($payment['reference']) ?></code> &middot; Status: <?= e($payment['status']) ?><?= $payment['channel'] ? ' (' . e($payment['channel']) . ')' : '' ?></p>
        <?php endif; ?>
      </div>

      <div>
        <?php if ($order['status'] === 'paid'): ?>
          <div class="summary-card">
            <h2 class="small-title">Start packing</h2>
            <form method="post" action="<?= e(url('admin/orders/' . (int) $order['id'] . '/status')) ?>">
              <?= Csrf::field() ?>
              <input type="hidden" name="to_status" value="processing">
              <button class="btn btn-quiet" type="submit">Mark as processing</button>
            </form>
          </div>
        <?php endif; ?>

        <?php $isPickup = $order['fulfilment_method'] === 'pickup'; ?>
        <?php if (in_array($order['status'], ['paid', 'processing'], true)): ?>
          <div class="summary-card section-gap">
            <h2 class="small-title"><?= $isPickup ? 'Mark ready for pickup &amp; email customer' : 'Mark dispatched &amp; email customer' ?></h2>
            <form class="form" method="post" action="<?= e(url('admin/orders/' . (int) $order['id'] . '/status')) ?>">
              <?= Csrf::field() ?>
              <input type="hidden" name="to_status" value="dispatched">
              <?php if (!$isPickup): ?>
                <?php form_field(['label' => 'Courier name', 'name' => 'courier_name', 'required' => true, 'maxlength' => 80, 'hint' => 'Required for delivery orders.']); ?>
                <?php form_field(['label' => 'Tracking reference (optional)', 'name' => 'courier_tracking_ref', 'maxlength' => 80]); ?>
              <?php endif; ?>
              <button class="btn btn-primary" type="submit"><?= $isPickup ? 'Mark ready &amp; send email' : 'Mark dispatched &amp; send email' ?></button>
            </form>
          </div>
        <?php endif; ?>

        <?php if ($order['status'] === 'dispatched'): ?>
          <div class="summary-card">
            <h2 class="small-title"><?= $isPickup ? 'Confirm collection' : 'Confirm delivery' ?></h2>
            <form method="post" action="<?= e(url('admin/orders/' . (int) $order['id'] . '/status')) ?>">
              <?= Csrf::field() ?>
              <input type="hidden" name="to_status" value="delivered">
              <button class="btn btn-primary" type="submit"><?= $isPickup ? 'Mark collected &amp; send email' : 'Mark delivered &amp; send email' ?></button>
            </form>
          </div>
        <?php endif; ?>

        <?php if ($history): ?>
          <div class="summary-card section-gap">
            <h2 class="small-title">Status history</h2>
            <ul class="summary-list">
              <?php foreach ($history as $h): ?>
                <li>
                  <span><?= e(ucwords(str_replace('_', ' ', (string) $h['to_status']))) ?><?= !empty($h['note']) ? ' — ' . e($h['note']) : '' ?></span>
                  <span><?= e(date('j M Y, H:i', strtotime((string) $h['created_at']))) ?></span>
                </li>
              <?php endforeach; ?>
            </ul>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</section>

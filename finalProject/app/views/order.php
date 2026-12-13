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
/* Order confirmation and tracking page. Data from CheckoutController::order(): $order, $items, $history, $trackingUrl. */
$statusLabel = match ((string) $order['status']) {          // customer-friendly wording; pickup orders have no courier
    'pending_payment' => 'Waiting for payment',
    'dispatched' => $order['fulfilment_method'] === 'pickup' ? 'Ready for pickup' : 'On its way',
    'delivered' => $order['fulfilment_method'] === 'pickup' ? 'Collected' : 'Delivered',
    'cancelled' => 'Cancelled',
    default => ucwords(str_replace('_', ' ', (string) $order['status'])),
};
?>
<section class="section">
  <div class="container narrow">
    <h1 class="page-title">Order <?= e($order['public_ref']) ?></h1>
    <p class="lede">Status: <strong><?= e($statusLabel) ?></strong> &middot; Placed on <?= e(date('j F Y, g:i a', strtotime((string) $order['created_at']))) ?></p>

    <?php if ($trackingUrl): ?>
      <p class="alert alert-info" role="status">
        We have emailed you a private link to this page, so you can check your order status anytime. Please do not share it<br>
        
      </p>
    <?php endif; ?>

    <div class="summary-card">
      <h2 class="small-title">Items</h2>
      <ul class="summary-list">
        <?php foreach ($items as $item): ?>
          <li>
            <span><?= e($item['product_name']) ?> (<?= e($item['variant_label']) ?>) &times; <?= (int) $item['qty'] ?></span>
            <strong><?= e(money($item['line_total'])) ?></strong>
          </li>
        <?php endforeach; ?>
      </ul>
      <p class="bag-total"><span>Total paid online</span> <strong><?= e(money($order['total_charged'])) ?></strong></p>

      <h2 class="small-title section-gap">Fulfilment</h2>
      <dl class="details">
        <dt>Customer</dt><dd><?= e($order['customer_name']) ?></dd>
        <dt>Phone</dt><dd><?= e($order['phone']) ?></dd>
        <dt>Method</dt><dd><?= $order['fulfilment_method'] === 'delivery' ? 'Courier delivery (pay courier directly)' : 'Pickup in ' . e(business_location()) ?></dd>
        <?php if ($order['fulfilment_method'] === 'delivery'): ?>
          <dt>Address</dt><dd><?= e($order['address_line']) ?>, <?= e($order['city']) ?>, <?= e($order['region']) ?><?= $order['digital_address'] ? ' (' . e($order['digital_address']) . ')' : '' ?></dd>
        <?php endif; ?>
        <?php if (!empty($order['courier_name'])): ?>
          <dt>Courier</dt><dd><?= e($order['courier_name']) ?></dd>
        <?php endif; ?>
        <?php if (!empty($order['courier_tracking_ref'])): ?>
          <dt>Tracking ref</dt><dd><strong><?= e($order['courier_tracking_ref']) ?></strong></dd>
        <?php endif; ?>
      </dl>

      <?php if ($history): ?>
        <h2 class="small-title section-gap">Updates</h2>
        <ul class="summary-list">
          <?php foreach ($history as $h): ?>
            <li>
              <span><?= e(ucwords(str_replace('_', ' ', (string) $h['to_status']))) ?><?= !empty($h['note']) ? ' — ' . e($h['note']) : '' ?></span>
              <span><?= e(date('j M Y, g:i a', strtotime((string) $h['created_at']))) ?></span>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </div>

    <?php if (!empty($returnRequest)): ?>
      <div class="summary-card section-gap">
        <h2 class="small-title"><?= e(ucfirst((string) $returnRequest['type'])) ?> request</h2>
        <p>Status: <strong><?= e(ucfirst((string) $returnRequest['status'])) ?></strong> &middot; Submitted <?= e(date('j M Y, g:i a', strtotime((string) $returnRequest['requested_at']))) ?></p>
        <p class="note"><?= e($returnRequest['reason']) ?></p>
      </div>
    <?php elseif (!empty($canReturn)): ?>
      <div class="summary-card section-gap">
                <h2 class="small-title">Request a return or exchange (within 48 hours of <?= $order['fulfilment_method'] === 'pickup' ? 'collection' : 'dispatch' ?>)</h2>
        <form class="form" method="post" action="<?= e(url('order/' . $order['public_ref'] . '/return')) ?>">
          <?= Csrf::field() ?>
          <?php if (!empty($token)): ?><input type="hidden" name="token" value="<?= e($token) ?>"><?php endif; ?>
          <div class="field">
            <label for="f-ret-type">Request type</label>
            <select id="f-ret-type" name="type" required>
              <option value="return">Return</option>
              <option value="exchange">Exchange</option>
            </select>
          </div>
          <div class="field">
            <label for="f-ret-reason">Reason (at least 10 characters)</label>
            <textarea id="f-ret-reason" name="reason" maxlength="500" minlength="10" required placeholder="Tell us what arrived damaged, incorrect, or leaking."></textarea>
          </div>
          <button class="btn btn-primary" type="submit">Submit request</button>
        </form>
      </div>
        <?php elseif (Order::returnWindowStart($order) !== null): ?><!-- the window started and has now closed -->
      <p class="note section-gap">The 48-hour online return/exchange window after <?= $order['fulfilment_method'] === 'pickup' ? 'collection' : 'dispatch' ?> has closed. If you still need help, message us on WhatsApp.</p>
    <?php endif; ?>

    <p class="bag-summary-actions">
      <a class="btn btn-primary" href="<?= e(url('shop')) ?>">Continue shopping</a>
      <a class="btn btn-quiet" href="<?= e(whatsapp_link('Hello Pamfet Glow, I have a question about order ' . $order['public_ref'])) ?>" rel="noopener">Ask on WhatsApp</a>
    </p>
  </div>
</section>

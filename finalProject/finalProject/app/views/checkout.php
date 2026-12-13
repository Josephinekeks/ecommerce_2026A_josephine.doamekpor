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
/* Checkout page. Data from CheckoutController: $lines, $subtotal, $values, $errors, $error, $regions, $customer. */
$isDelivery = ($values['fulfilment_method'] ?? 'delivery') === 'delivery';
?>
<section class="section">
  <div class="container">
    <h1 class="page-title">Checkout</h1>
    <?php if (!$customer): ?>
      <p class="lede">Checking out as a guest. Already have an account? <a href="<?= e(url('login?next=' . rawurlencode('/checkout'))) ?>">Log in</a>.</p>
    <?php else: ?>
      <p class="lede">Ordering as <strong><?= e($customer['name']) ?></strong> (<?= e($customer['email']) ?>).</p>
    <?php endif; ?>

    <?php if ($error): ?><p class="alert alert-error" role="alert"><?= e($error) ?></p><?php endif; ?>

    <div class="checkout-grid">
      <form class="form" method="post" action="<?= e(url('checkout')) ?>" data-checkout-form>
        <?= Csrf::field() ?>

        <h2 class="small-title">1. Contact details</h2>
        <?php form_field(['label' => 'Full name', 'name' => 'customer_name', 'value' => $values['customer_name'], 'error' => $errors['customer_name'] ?? null, 'autocomplete' => 'name', 'required' => true]); ?>
        <?php form_field(['label' => 'Email address', 'name' => 'email', 'type' => 'email', 'value' => $values['email'], 'error' => $errors['email'] ?? null, 'autocomplete' => 'email', 'hint' => 'We send your order confirmation and tracking link here.', 'required' => true]); ?>
        <?php form_field(['label' => 'Phone number', 'name' => 'phone', 'type' => 'tel', 'value' => $values['phone'], 'error' => $errors['phone'] ?? null, 'autocomplete' => 'tel', 'hint' => 'Used by the courier or for Accra pickup updates.', 'required' => true]); ?>

        <h2 class="small-title section-gap">2. Delivery or pickup</h2>
        <div class="radio-group">
          <label class="radio-card">
            <input type="radio" name="fulfilment_method" value="delivery"<?= $isDelivery ? ' checked' : '' ?>>
            <span>
              <strong>Courier delivery across Ghana</strong>
              <small>Pay the courier directly on delivery. No delivery fee is added online.</small>
            </span>
          </label>
          <label class="radio-card">
            <input type="radio" name="fulfilment_method" value="pickup"<?= !$isDelivery ? ' checked' : '' ?>>
            <span>
              <strong>Pickup in <?= e(business_location()) ?></strong>
              <small>No courier fee. We will contact you when your order is ready.</small>
            </span>
          </label>
        </div>

        <div data-delivery-fields<?= $isDelivery ? '' : ' hidden' ?>>
          <div class="field<?= !empty($errors['region']) ? ' has-error' : '' ?>">
            <label for="f-region">Region</label>
            <select id="f-region" name="region"<?= $isDelivery ? ' required' : '' ?>>
              <?php foreach ($regions as $reg): ?>
                <option value="<?= e($reg) ?>"<?= ($values['region'] === $reg) ? ' selected' : '' ?>><?= e($reg) ?></option>
              <?php endforeach; ?>
            </select>
            <?php if (!empty($errors['region'])): ?><p class="error"><?= e($errors['region']) ?></p><?php endif; ?>
          </div>
          <?php form_field(['label' => 'City or town', 'name' => 'city', 'value' => $values['city'], 'error' => $errors['city'] ?? null, 'required' => $isDelivery]); ?>
          <?php form_field(['label' => 'Street address or landmark', 'name' => 'address_line', 'value' => $values['address_line'], 'error' => $errors['address_line'] ?? null, 'required' => $isDelivery]); ?>
          <?php form_field(['label' => 'GhanaPost GPS (optional)', 'name' => 'digital_address', 'value' => $values['digital_address'], 'error' => $errors['digital_address'] ?? null, 'hint' => 'For example GA-183-8164']); ?>
        </div>

        <div class="field">
          <label for="f-notes">Delivery or order notes (optional)</label>
          <textarea id="f-notes" name="notes" maxlength="500"><?= e($values['notes']) ?></textarea>
        </div>

        <div class="field<?= !empty($errors['privacy']) ? ' has-error' : '' ?>">
          <label class="check">
            <input type="checkbox" name="privacy" value="1"<?= !empty($values['privacy']) ? ' checked' : '' ?> required>
            <span>I accept the <a href="<?= e(url('privacy')) ?>" target="_blank" rel="noopener">Privacy Notice</a> and <a href="<?= e(url('delivery-and-returns')) ?>" target="_blank" rel="noopener">Delivery &amp; Returns Policy</a>.</span>
          </label>
          <?php if (!empty($errors['privacy'])): ?><p class="error"><?= e($errors['privacy']) ?></p><?php endif; ?>
        </div>

        <label class="check">
          <input type="checkbox" name="marketing" value="1"<?= !empty($values['marketing']) ? ' checked' : '' ?>>
          <span>Email me about new products and restocks (optional)</span>
        </label>

        <button class="btn btn-primary" type="submit">Pay <?= e(money($subtotal)) ?> with Paystack</button>
      </form>

      <aside class="summary-card" aria-label="Order summary">
        <h2 class="small-title">Order summary</h2>
        <ul class="summary-list">
          <?php foreach ($lines as $line): ?>
            <li>
              <span><?= e($line['product_name']) ?> (<?= e($line['label']) ?>) &times; <?= (int) $line['qty'] ?></span>
              <strong><?= e(money($line['line_total'])) ?></strong>
            </li>
          <?php endforeach; ?>
        </ul>
        <p class="bag-total"><span>Total to pay online</span> <strong><?= e(money($subtotal)) ?></strong></p>
        <p class="note">Products only. If you choose courier delivery, you pay the courier directly when your order arrives, so no courier fee is charged or stored here.</p>
        <p><a class="text-link" href="<?= e(url('cart')) ?>">Edit bag</a></p>
      </aside>
    </div>
  </div>
</section>

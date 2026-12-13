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
<?php /* Account page. Data from AccountController: $customer, $orders and $errors (for the change-password form). */ ?>
<section class="section">
  <div class="container">
    <h1 class="page-title">Your account</h1>

    <div class="account-grid">
      <!-- Left: the customer's details and the log out button -->
      <div>
        <h2 class="small-title">Your details</h2>
        <dl class="details">
          <dt>Name</dt><dd><?= e($customer['name']) ?></dd>
          <dt>Email</dt>
          <dd><?= e($customer['email']) ?>
            <?php if ($customer['email_verified_at']): ?><span class="badge badge-in">Confirmed</span>
            <?php else: ?><span class="badge badge-low">Not confirmed yet</span><?php endif; ?></dd>
          <?php if ($customer['phone']): ?><dt>Phone</dt><dd><?= e($customer['phone']) ?></dd><?php endif; ?>
        </dl>
        <?php if (!$customer['email_verified_at']): ?>
          <p class="note">Open the confirmation email we sent when you signed up and tap its link.</p>
        <?php endif; ?>
        <form method="post" action="<?= e(url('logout')) ?>"><!-- logging out is a POST so another website cannot trigger it with a link -->
          <?= Csrf::field() ?>
          <button class="btn btn-quiet" type="submit">Log out</button>
        </form>
      </div>

      <!-- Right: the customer's own orders -->
      <div>
        <h2 class="small-title">Order history</h2>
        <?php if ($orders): ?>
          <div class="table-wrap">
            <table class="table">
              <thead><tr><th scope="col">Order</th><th scope="col">Date</th><th scope="col">Status</th><th scope="col">Total</th></tr></thead>
              <tbody>
                <?php foreach ($orders as $o): ?>
                  <tr>
                    <td><a href="<?= e(url('order/' . $o['public_ref'])) ?>"><?= e($o['public_ref']) ?></a></td>
                    <td><?= e(date('j M Y', strtotime((string) $o['created_at']))) ?></td>
                    <td><?= e(ucwords(str_replace('_', ' ', (string) $o['status']))) ?></td>
                    <td><?= e(money($o['total_charged'])) ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php else: ?>
          <p class="note">You have not placed an order with this account yet. <a href="<?= e(url('shop')) ?>">Browse the shop</a>.</p>
        <?php endif; ?>
      </div>
    </div>

    <!-- Change password -->
    <h2 class="small-title section-gap">Change your password</h2>
    <form class="form" method="post" action="<?= e(url('account/password')) ?>">
      <?= Csrf::field() ?>
      <?php form_field(['label' => 'Current password', 'name' => 'current_password', 'type' => 'password', 'error' => $errors['current_password'] ?? null, 'autocomplete' => 'current-password', 'required' => true]); ?>
      <?php form_field(['label' => 'New password', 'name' => 'new_password', 'type' => 'password', 'error' => $errors['new_password'] ?? null, 'autocomplete' => 'new-password', 'hint' => Validator::PASSWORD_HINT, 'maxlength' => Validator::PASSWORD_MAX, 'minlength' => Validator::PASSWORD_MIN, 'required' => true, 'password_rules' => true]); ?>
      <?php form_field(['label' => 'Confirm new password', 'name' => 'new_password_confirm', 'type' => 'password', 'autocomplete' => 'new-password', 'required' => true]); ?>
      <button class="btn btn-primary" type="submit">Change password</button>
    </form>
  </div>
</section>

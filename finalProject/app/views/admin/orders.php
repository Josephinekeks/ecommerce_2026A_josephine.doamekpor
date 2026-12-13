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
<?php /* Admin orders list. Data: $admin, $orders, $status, $q. */ ?>
<section class="section">
  <div class="container">
    <h1 class="page-title">Orders</h1>

    <form class="filter-bar" method="get" action="<?= e(url('admin/orders')) ?>">
      <label class="sr-only" for="ord-q">Search orders</label>
      <input id="ord-q" type="search" name="q" value="<?= e($q) ?>" placeholder="Search ref, customer or email" maxlength="80">
      <label class="sr-only" for="ord-status">Status</label>
      <select id="ord-status" name="status">
        <option value="">All statuses</option>
        <?php foreach (['paid', 'processing', 'dispatched', 'delivered', 'pending_payment', 'cancelled', 'refunded'] as $s): ?>
          <option value="<?= e($s) ?>"<?= $status === $s ? ' selected' : '' ?>><?= e(ucwords(str_replace('_', ' ', $s))) ?></option>
        <?php endforeach; ?>
      </select>
      <button class="btn btn-primary" type="submit">Filter</button>
    </form>

    <?php if (!$orders): ?>
      <p class="note">No orders match that filter yet.</p>
    <?php else: ?>
      <div class="table-wrap">
        <table class="table">
          <thead>
            <tr>
              <th scope="col">Order</th>
              <th scope="col">Customer</th>
              <th scope="col">Fulfilment</th>
              <th scope="col">Status</th>
              <th scope="col">Paid online</th>
              <th scope="col">Date</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($orders as $o): ?>
              <tr>
                <td><a href="<?= e(url('admin/orders/' . (int) $o['id'])) ?>"><strong><?= e($o['public_ref']) ?></strong></a></td>
                <td><?= e($o['customer_name']) ?><br><small class="note"><?= e($o['phone']) ?></small></td>
                <td><?= $o['fulfilment_method'] === 'delivery' ? 'Courier delivery' : 'Pickup' ?></td>
                <td><span class="badge badge-<?= $o['status'] === 'paid' || $o['status'] === 'delivered' ? 'in' : ($o['status'] === 'pending_payment' ? 'out' : 'low') ?>"><?= e(ucwords(str_replace('_', ' ', (string) $o['status']))) ?></span></td>
                <td><?= e(money($o['total_charged'])) ?></td>
                <td><?= e(date('j M Y, H:i', strtotime((string) $o['created_at']))) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</section>

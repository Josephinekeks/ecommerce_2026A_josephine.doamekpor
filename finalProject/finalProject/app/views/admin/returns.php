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
<?php /* Owner-only returns & exchanges queue. Data: $admin, $requests. */ ?>
<section class="section">
  <div class="container">
    <h1 class="page-title">Returns &amp; exchanges</h1>

    <?php if (!$requests): ?>
      <p class="note">No return or exchange requests have been submitted yet.</p>
    <?php else: ?>
      <div class="table-wrap">
        <table class="table">
          <thead>
            <tr>
              <th scope="col">Order</th>
              <th scope="col">Customer</th>
              <th scope="col">Type &amp; Reason</th>
              <th scope="col">Status</th>
              <th scope="col">Owner action</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($requests as $r): ?>
              <tr>
                <td><a href="<?= e(url('admin/orders/' . (int) $r['order_id'])) ?>"><strong><?= e($r['public_ref']) ?></strong></a><br>
                  <small class="note">Requested <?= e(date('j M Y, H:i', strtotime((string) $r['requested_at']))) ?></small></td>
                <td><?= e($r['customer_name']) ?><br><small class="note"><?= e($r['phone']) ?></small></td>
                <td><strong><?= e(ucfirst((string) $r['type'])) ?></strong><br><?= e($r['reason']) ?></td>
                <td><span class="badge badge-<?= $r['status'] === 'approved' || $r['status'] === 'completed' ? 'in' : ($r['status'] === 'rejected' ? 'out' : 'low') ?>"><?= e(ucfirst((string) $r['status'])) ?></span></td>
                <td>
                  <form class="inline-form" method="post" action="<?= e(url('admin/returns/' . (int) $r['id'] . '/decide')) ?>">
                    <?= Csrf::field() ?>
                    <?php if ($r['status'] === 'requested'): ?>
                      <button class="btn btn-primary" type="submit" name="decision" value="approved">Approve</button>
                      <button class="btn btn-quiet" type="submit" name="decision" value="rejected">Reject</button>
                    <?php elseif ($r['status'] === 'approved'): ?>
                      <button class="btn btn-primary" type="submit" name="decision" value="completed">Mark completed</button>
                    <?php else: ?>
                      <span class="note">Closed</span>
                    <?php endif; ?>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</section>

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
<?php /* Admin products & private expiry overview. Data: $admin, $products. */ ?>
<section class="section">
  <div class="container">
    <div class="section-head">
      <h1 class="page-title">Products &amp; stock</h1>
      <?php if ($admin['role'] === 'owner'): ?>
        <a class="btn btn-primary" href="<?= e(url('admin/products/new')) ?>">Add product</a>
      <?php endif; ?>
    </div>

    <div class="table-wrap">
      <table class="table">
        <thead>
          <tr>
            <th scope="col">Product</th>
            <th scope="col">Category</th>
            <th scope="col">Options</th>
            <th scope="col">Sellable stock</th>
            <th scope="col">Earliest batch expiry (private)</th>
            <th scope="col">Visibility</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($products as $p): ?>
            <tr>
              <td>
                <a href="<?= e(url('admin/products/' . (int) $p['id'])) ?>"><strong><?= e($p['name']) ?></strong></a><br>
                <small class="note"><?= e($p['brand']) ?></small>
              </td>
              <td><?= e($p['category']) ?></td>
              <td><?= (int) $p['variant_count'] ?></td>
              <td><?= (int) $p['available_qty'] ?></td>
              <td><?= $p['earliest_expiry'] ? e(date('j M Y', strtotime((string) $p['earliest_expiry']))) : '—' ?></td>
              <td><span class="badge badge-<?= (int) $p['is_active'] === 1 ? 'in' : 'out' ?>"><?= (int) $p['is_active'] === 1 ? 'Active' : 'Hidden' ?></span></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</section>

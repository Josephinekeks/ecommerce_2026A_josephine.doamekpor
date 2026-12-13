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
/* Owner page: add, rename and remove brands. Data from AdminController:
   $admin, $editing (the brand being edited, or null when adding), $values, $errors, $brands. */
$formAction = $editing ? url('admin/brands/' . (int) $editing['id']) : url('admin/brands');
?>
<section class="section admin-page">
  <div class="container">
    <div class="page-head">
      <h1 class="page-title">Brands</h1>
      <p class="note">The makers of the products Pamfet Glow resells. Customers can filter the shop by brand.</p>
    </div>

    <div class="admin-split">
      <div class="panel">
        <h2 class="small-title"><?= $editing ? 'Rename “' . e($editing['name']) . '”' : 'Add a brand' ?></h2>
        <form class="form" method="post" action="<?= e($formAction) ?>">
          <?= Csrf::field() ?>
          <?php form_field(['label' => 'Brand name', 'name' => 'name', 'value' => $values['name'], 'error' => $errors['name'] ?? null,
              'required' => true, 'minlength' => 2, 'maxlength' => BrandAdmin::NAME_MAX, 'hint' => '2 to ' . BrandAdmin::NAME_MAX . ' characters, written the way the brand writes it.']); ?>
          <div class="form-actions">
            <button class="btn btn-primary" type="submit"><?= $editing ? 'Save changes' : 'Add brand' ?></button>
            <?php if ($editing): ?><a class="btn btn-quiet" href="<?= e(url('admin/brands')) ?>">Cancel</a><?php endif; ?>
          </div>
        </form>

        <?php if ($editing): ?>
          <form class="remove-form" method="post" action="<?= e(url('admin/brands/' . (int) $editing['id'] . '/delete')) ?>">
            <?= Csrf::field() ?>
            <p class="note">Remove only works when no product uses this brand.</p>
            <button class="btn btn-danger" type="submit">Remove this brand</button>
          </form>
        <?php endif; ?>
      </div>

      <div class="panel">
        <h2 class="small-title">All brands (<?= count($brands) ?>)</h2>
        <?php if (!$brands): ?>
          <p class="note">No brands yet. Add the first one with the form.</p>
        <?php else: ?>
          <div class="table-wrap">
            <table class="table">
              <thead>
                <tr><th scope="col">Name</th><th scope="col">Products</th><th scope="col">Action</th></tr>
              </thead>
              <tbody>
                <?php foreach ($brands as $b): ?>
                  <tr<?= $editing && (int) $editing['id'] === (int) $b['id'] ? ' class="is-current"' : '' ?>>
                    <td><?= e($b['name']) ?></td>
                    <td><?= (int) $b['product_count'] ?></td>
                    <td><a class="btn btn-quiet btn-small" href="<?= e(url('admin/brands/' . (int) $b['id'])) ?>" aria-label="Edit <?= e($b['name']) ?>">Edit</a></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</section>

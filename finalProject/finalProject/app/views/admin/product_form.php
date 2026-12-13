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
/* Admin product form, variants & private batch stock. Data: $admin, $product, $values, $errors, $brands, $categories, $variants, $batches. */
$isOwner = $admin['role'] === 'owner';
$action = $product ? url('admin/products/' . (int) $product['id']) : url('admin/products/new');
?>
<section class="section">
  <div class="container">
    <p><a class="text-link" href="<?= e(url('admin/products')) ?>">&larr; All products</a></p>
    <h1 class="page-title"><?= $product ? 'Manage: ' . e($product['name']) : 'Add product' ?></h1>

    <div class="checkout-grid">
      <div>
        <h2 class="small-title">Product details</h2>
        <?php if (!$isOwner): ?><p class="alert alert-info">Staff accounts can record stock batches below. Only the owner can edit product details or prices.</p><?php endif; ?>
        <form class="form" method="post" action="<?= e($action) ?>" enctype="multipart/form-data">
          <?= Csrf::field() ?>
          <?php form_field(['label' => 'Product name', 'name' => 'name', 'value' => $values['name'], 'error' => $errors['name'] ?? null, 'required' => true]); ?>

          <div class="field<?= !empty($errors['brand_id']) ? ' has-error' : '' ?>">
            <label for="f-brand_id">Brand</label>
            <select id="f-brand_id" name="brand_id">
              <option value="">Select existing brand</option>
              <?php foreach ($brands as $b): ?>
                <option value="<?= (int) $b['id'] ?>"<?= (string) ($values['brand_id'] ?? '') === (string) $b['id'] ? ' selected' : '' ?>><?= e($b['name']) ?></option>
              <?php endforeach; ?>
            </select>
            <?php if (!empty($errors['brand_id'])): ?><p class="error"><?= e($errors['brand_id']) ?></p><?php endif; ?>
          </div>
          <?php form_field(['label' => 'Or add new brand (optional)', 'name' => 'new_brand', 'value' => $values['new_brand'] ?? '']); ?>

          <div class="field<?= !empty($errors['category_id']) ? ' has-error' : '' ?>">
            <label for="f-category_id">Category</label>
            <select id="f-category_id" name="category_id" required>
              <option value="">Choose category</option>
              <?php foreach ($categories as $c): ?>
                <option value="<?= (int) $c['id'] ?>"<?= (string) ($values['category_id'] ?? '') === (string) $c['id'] ? ' selected' : '' ?>><?= e(($c['parent_id'] ? '– ' : '') . $c['name']) ?></option>
              <?php endforeach; ?>
            </select>
            <?php if (!empty($errors['category_id'])): ?><p class="error"><?= e($errors['category_id']) ?></p><?php endif; ?>
          </div>

          <div class="field">
            <label for="f-description">Description</label>
            <textarea id="f-description" name="description" maxlength="2000"><?= e($values['description'] ?? '') ?></textarea>
          </div>
          <div class="field">
            <label for="f-ingredients">Ingredients</label>
            <textarea id="f-ingredients" name="ingredients" maxlength="2000"><?= e($values['ingredients'] ?? '') ?></textarea>
          </div>
          <div class="field">
            <label for="f-how_to_use">How to use</label>
            <textarea id="f-how_to_use" name="how_to_use" maxlength="2000"><?= e($values['how_to_use'] ?? '') ?></textarea>
          </div>

          <div class="field<?= !empty($errors['image']) ? ' has-error' : '' ?>">
            <label for="f-image">Product photo (JPG, JFIF, PNG, or WebP, max 2 MB)</label>
            <input id="f-image" type="file" name="image" accept="image/jpeg,image/png,image/webp,.jpg,.jpeg,.jfif,.png,.webp">
            <?php if (!empty($errors['image'])): ?><p class="error"><?= e($errors['image']) ?></p><?php endif; ?>
            <?php if (!empty($values['image_path'])): ?>
              <p class="hint">Current photo: <?= e(basename((string) $values['image_path'])) ?></p>
            <?php endif; ?>
          </div>

          <label class="check">
            <input type="checkbox" name="is_active" value="1"<?= !empty($values['is_active']) ? ' checked' : '' ?>>
            <span>Show product in the shop</span>
          </label>

          <?php if ($isOwner): ?>
            <button class="btn btn-primary" type="submit"><?= $product ? 'Save product' : 'Create product' ?></button>
          <?php endif; ?>
        </form>
      </div>

      <?php if ($product): ?>
        <div>
          <div class="summary-card">
            <h2 class="small-title">Sizes &amp; shades</h2>
            <?php if ($variants): ?>
              <ul class="summary-list">
                <?php foreach ($variants as $v): ?>
                  <li>
                    <div>
                      <strong><?= e($v['label']) ?></strong> (<code><?= e($v['sku']) ?></code>)<br>
                      <small class="note">Sellable: <?= (int) $v['available_qty'] ?></small>
                    </div>
                    <?php if ($isOwner): ?>
                      <form class="inline-form" method="post" action="<?= e(url('admin/products/' . (int) $product['id'] . '/variant/update')) ?>">
                        <?= Csrf::field() ?>
                        <input type="hidden" name="variant_id" value="<?= (int) $v['id'] ?>">
                        <input type="text" name="price" value="<?= e($v['price']) ?>" aria-label="Price" size="7" required>
                        <input type="text" name="low_stock_threshold" value="<?= (int) $v['low_stock_threshold'] ?>" aria-label="Low stock threshold" size="3" required>
                        <label><input type="checkbox" name="is_active" value="1"<?= (int) $v['is_active'] === 1 ? ' checked' : '' ?>> Active</label>
                        <button class="btn btn-quiet" type="submit">Save</button>
                      </form>
                    <?php else: ?>
                      <strong><?= e(money($v['price'])) ?></strong>
                    <?php endif; ?>
                  </li>
                <?php endforeach; ?>
              </ul>
            <?php else: ?>
              <p class="note">No sizes or shades yet.</p>
            <?php endif; ?>

            <?php if ($isOwner): ?>
              <h3 class="small-title section-gap">Add size or shade</h3>
              <form class="form" method="post" action="<?= e(url('admin/products/' . (int) $product['id'] . '/variant')) ?>">
                <?= Csrf::field() ?>
                <?php form_field(['label' => 'Option label (e.g. 50 ml, Medium)', 'name' => 'label', 'required' => true]); ?>
                <?php form_field(['label' => 'SKU code', 'name' => 'sku', 'required' => true]); ?>
                <?php form_field(['label' => 'Price (GHS)', 'name' => 'price', 'required' => true]); ?>
                <?php form_field(['label' => 'Low-stock warning level', 'name' => 'low_stock_threshold', 'value' => '3', 'required' => true]); ?>
                <button class="btn btn-primary" type="submit">Add option</button>
              </form>
            <?php endif; ?>
          </div>

          <?php if ($variants): ?>
            <div class="summary-card section-gap">
              <h2 class="small-title">Add stock batch (expiry dates stay private)</h2>
              <form class="form" method="post" action="<?= e(url('admin/products/' . (int) $product['id'] . '/batch')) ?>">
                <?= Csrf::field() ?>
                <div class="field">
                  <label for="f-batch-variant">Option</label>
                  <select id="f-batch-variant" name="variant_id" required>
                    <?php foreach ($variants as $v): ?>
                      <option value="<?= (int) $v['id'] ?>"><?= e($v['label']) ?> (<?= e($v['sku']) ?>)</option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <?php form_field(['label' => 'Quantity received', 'name' => 'qty_received', 'required' => true]); ?>
                <?php form_field(['label' => 'Batch code (optional)', 'name' => 'batch_code']); ?>
                <?php form_field(['label' => 'Expiry date (private, optional)', 'name' => 'expiry_date', 'type' => 'date', 'min' => date('Y-m-d', strtotime('+1 day'))]); ?>
                <button class="btn btn-primary" type="submit">Record stock batch</button>
              </form>

              <?php if ($batches): ?>
                <h3 class="small-title section-gap">Batches on record</h3>
                <ul class="summary-list">
                  <?php foreach ($batches as $b):
                    $isExpired = !empty($b['expiry_date']) && $b['expiry_date'] < date('Y-m-d');
                  ?>
                    <li>
                      <div>
                        <strong><?= e($b['variant_label']) ?></strong> <?= $b['batch_code'] ? '(' . e($b['batch_code']) . ')' : '' ?><br>
                        <small class="note">
                          Remaining: <?= (int) $b['qty_remaining'] ?> / <?= (int) $b['qty_received'] ?>
                          &middot; Expiry: <?= $b['expiry_date'] ? e(date('j M Y', strtotime((string) $b['expiry_date']))) : 'None' ?>
                          <?= $isExpired ? ' (Expired — hidden from shop)' : '' ?>
                        </small>
                      </div>
                      <?php if ($isOwner && (int) $b['qty_remaining'] > 0): ?>
                        <form method="post" action="<?= e(url('admin/products/' . (int) $product['id'] . '/batch/writeoff')) ?>">
                          <?= Csrf::field() ?>
                          <input type="hidden" name="batch_id" value="<?= (int) $b['id'] ?>">
                          <button class="btn btn-quiet" type="submit">Write off</button>
                        </form>
                      <?php endif; ?>
                    </li>
                  <?php endforeach; ?>
                </ul>
              <?php endif; ?>
            </div>
          <?php endif; ?>

          <!-- Skin quiz tags: the quiz only recommends what is tagged here -->
          <div class="summary-card section-gap">
            <h2 class="small-title">Skin quiz tags</h2>
            <p class="note">Leave all skin types empty if the product suits everyone. Always tick every ingredient it contains, so customers who avoid it never see it.</p>
            <?php
            $groupTitles = ['skin_type' => 'Made for these skin types', 'concern' => 'Helps with', 'goal' => 'Supports these goals', 'ingredient_flag' => 'Contains (used for allergy and conflict rules)'];
            ?>
            <?php if ($isOwner): ?><form class="form tag-form" method="post" action="<?= e(url('admin/products/' . (int) $product['id'] . '/tags')) ?>"><?= Csrf::field() ?><?php endif; ?>
              <?php foreach ($groupTitles as $type => $title): ?>
                <?php if (!empty($skinAttributes[$type])): ?>
                  <fieldset class="tag-group">
                    <legend><?= e($title) ?></legend>
                    <?php foreach ($skinAttributes[$type] as $a): ?>
                      <label class="check">
                        <input type="checkbox" name="tags[]" value="<?= (int) $a['id'] ?>"<?= in_array((int) $a['id'], $tagIds, true) ? ' checked' : '' ?><?= $isOwner ? '' : ' disabled' ?>>
                        <span><?= e($a['name']) ?></span>
                      </label>
                    <?php endforeach; ?>
                  </fieldset>
                <?php endif; ?>
              <?php endforeach; ?>
            <?php if ($isOwner): ?>
              <button class="btn btn-primary" type="submit">Save tags</button>
            </form><?php endif; ?>
          </div>
        </div>
      <?php endif; ?>
    </div>
  </div>
</section>

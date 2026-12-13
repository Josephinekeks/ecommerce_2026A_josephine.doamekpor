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
/* Owner page: add, edit and remove categories. Data from AdminController:
   $admin, $editing (the category being edited, or null when adding), $values, $errors, $categories, $parents. */
$formAction = $editing ? url('admin/categories/' . (int) $editing['id']) : url('admin/categories');
?>
<section class="section admin-page">
  <div class="container">
    <div class="page-head">
      <h1 class="page-title">Categories</h1>
      <p class="note">Categories group products in the shop menu, for example Face care, then Serums inside it.</p>
    </div>

    <div class="admin-split">
      <!-- The form: "Add" by default, "Edit" when a category was picked from the list -->
      <div class="panel">
        <h2 class="small-title"><?= $editing ? 'Edit “' . e($editing['name']) . '”' : 'Add a category' ?></h2>
        <form class="form" method="post" action="<?= e($formAction) ?>">
          <?= Csrf::field() ?><!-- the hidden token that proves the form came from this site -->
          <?php form_field(['label' => 'Name', 'name' => 'name', 'value' => $values['name'], 'error' => $errors['name'] ?? null,
              'required' => true, 'minlength' => 2, 'maxlength' => CategoryAdmin::NAME_MAX, 'hint' => '2 to ' . CategoryAdmin::NAME_MAX . ' characters.']); ?>

          <div class="field<?= !empty($errors['parent_id']) ? ' has-error' : '' ?>">
            <label for="f-parent_id">Sits inside</label>
            <select id="f-parent_id" name="parent_id"<?= !empty($errors['parent_id']) ? ' aria-invalid="true" aria-describedby="e-parent_id"' : '' ?>>
              <option value="">Nothing (a main category)</option>
              <?php foreach ($parents as $p): ?>
                <?php if ($editing && (int) $p['id'] === (int) $editing['id']) { continue; } // a category cannot sit inside itself ?>
                <option value="<?= (int) $p['id'] ?>"<?= $values['parent_id'] === (string) $p['id'] ? ' selected' : '' ?>><?= e($p['name']) ?></option>
              <?php endforeach; ?>
            </select>
            <?php if (!empty($errors['parent_id'])): ?><p class="error" id="e-parent_id"><?= e($errors['parent_id']) ?></p><?php endif; ?>
          </div>

          <?php form_field(['label' => 'Sort order (optional)', 'name' => 'sort_order', 'type' => 'number', 'value' => $values['sort_order'],
              'error' => $errors['sort_order'] ?? null, 'min' => 0, 'hint' => 'Smaller numbers show first. Blank means 0.']); ?>

          <div class="form-actions">
            <button class="btn btn-primary" type="submit"><?= $editing ? 'Save changes' : 'Add category' ?></button>
            <?php if ($editing): ?><a class="btn btn-quiet" href="<?= e(url('admin/categories')) ?>">Cancel</a><?php endif; ?>
          </div>
        </form>

        <?php if ($editing): ?>
          <!-- Remove: a separate small form. The server refuses if products or sub-categories still use it. -->
          <form class="remove-form" method="post" action="<?= e(url('admin/categories/' . (int) $editing['id'] . '/delete')) ?>">
            <?= Csrf::field() ?>
            <p class="note">Remove only works when no product and no sub-category uses this category.</p>
            <button class="btn btn-danger" type="submit">Remove this category</button>
          </form>
        <?php endif; ?>
      </div>

      <!-- The list of every category, main ones first with their sub-categories under them -->
      <div class="panel">
        <h2 class="small-title">All categories (<?= count($categories) ?>)</h2>
        <?php if (!$categories): ?>
          <p class="note">No categories yet. Add the first one with the form.</p>
        <?php else: ?>
          <div class="table-wrap">
            <table class="table">
              <thead>
                <tr><th scope="col">Name</th><th scope="col">Products</th><th scope="col">Order</th><th scope="col">Action</th></tr>
              </thead>
              <tbody>
                <?php foreach ($categories as $c): ?>
                  <tr<?= $editing && (int) $editing['id'] === (int) $c['id'] ? ' class="is-current"' : '' ?>>
                    <td>
                      <?php if ($c['parent_id'] !== null): ?><span class="sub-mark" aria-hidden="true">↳</span><?php endif; ?>
                      <?= e($c['name']) ?>
                      <?php if ($c['parent_id'] !== null): ?><small class="note block">in <?= e($c['parent_name']) ?></small><?php endif; ?>
                    </td>
                    <td><?= (int) $c['product_count'] ?></td>
                    <td><?= (int) $c['sort_order'] ?></td>
                    <td><a class="btn btn-quiet btn-small" href="<?= e(url('admin/categories/' . (int) $c['id'])) ?>" aria-label="Edit <?= e($c['name']) ?>">Edit</a></td>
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

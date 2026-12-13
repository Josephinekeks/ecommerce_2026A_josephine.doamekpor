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
<?php /* Owner-only staff management. Data: $admin, $staff, $values, $errors. */ ?>
<section class="section">
  <div class="container">
    <h1 class="page-title">Staff accounts</h1>

    <div class="checkout-grid">
      <div class="summary-card">
        <h2 class="small-title">Existing accounts</h2>
        <div class="table-wrap">
          <table class="table">
            <thead>
              <tr><th scope="col">Name</th><th scope="col">Role</th><th scope="col">Status</th><th scope="col">Action</th></tr>
            </thead>
            <tbody>
              <?php foreach ($staff as $s): ?>
                <tr>
                  <td><?= e($s['name']) ?><br><small class="note"><?= e($s['email']) ?></small></td>
                  <td><?= e(ucfirst((string) $s['role'])) ?></td>
                  <td><span class="badge badge-<?= (int) $s['is_active'] === 1 ? 'in' : 'out' ?>"><?= (int) $s['is_active'] === 1 ? 'Active' : 'Disabled' ?></span></td>
                  <td>
                    <?php if ((int) $s['id'] !== (int) $admin['id']): ?>
                      <form method="post" action="<?= e(url('admin/staff/toggle')) ?>">
                        <?= Csrf::field() ?>
                        <input type="hidden" name="admin_id" value="<?= (int) $s['id'] ?>">
                        <button class="btn btn-quiet" type="submit"><?= (int) $s['is_active'] === 1 ? 'Disable' : 'Enable' ?></button>
                      </form>
                    <?php else: ?>
                      <span class="note">Current user</span>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>

      <div>
        <h2 class="small-title">Add staff or owner</h2>
        <form class="form" method="post" action="<?= e(url('admin/staff')) ?>">
          <?= Csrf::field() ?>
          <?php form_field(['label' => 'Full name', 'name' => 'name', 'value' => $values['name'], 'error' => $errors['name'] ?? null, 'required' => true]); ?>
          <?php form_field(['label' => 'Email address', 'name' => 'email', 'type' => 'email', 'value' => $values['email'], 'error' => $errors['email'] ?? null, 'required' => true]); ?>
          <div class="field">
            <label for="f-role">Role</label>
            <select id="f-role" name="role">
              <option value="staff"<?= ($values['role'] ?? 'staff') === 'staff' ? ' selected' : '' ?>>Staff (orders and stock batches)</option>
              <option value="owner"<?= ($values['role'] ?? '') === 'owner' ? ' selected' : '' ?>>Owner (full access)</option>
            </select>
          </div>
          <?php form_field(['label' => 'Password', 'name' => 'password', 'type' => 'password', 'error' => $errors['password'] ?? null, 'hint' => Validator::PASSWORD_HINT, 'maxlength' => Validator::PASSWORD_MAX, 'minlength' => Validator::PASSWORD_MIN, 'required' => true, 'password_rules' => true]); ?>
          <?php form_field(['label' => 'Confirm password', 'name' => 'password_confirm', 'type' => 'password', 'required' => true]); ?>
          <button class="btn btn-primary" type="submit">Create staff account</button>
        </form>
      </div>
    </div>
  </div>
</section>

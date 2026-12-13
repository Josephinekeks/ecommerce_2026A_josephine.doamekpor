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
<?php /* Admin login step 1: email & password. */ ?>
<section class="section">
  <div class="container narrow">
    <h1 class="page-title">Admin login</h1>
    <p class="lede">Authorised staff and owner access only.</p>
    <?php if (!empty($error)): ?><p class="alert alert-error" role="alert"><?= e($error) ?></p><?php endif; ?>
    <form class="form" method="post" action="<?= e(url('admin/login')) ?>">
      <?= Csrf::field() ?>
      <?php form_field(['label' => 'Admin email', 'name' => 'email', 'type' => 'email', 'value' => $email ?? '', 'autocomplete' => 'email', 'required' => true]); ?>
      <?php form_field(['label' => 'Password', 'name' => 'password', 'type' => 'password', 'autocomplete' => 'current-password', 'required' => true]); ?>
      <button class="btn btn-primary" type="submit">Log in</button>
    </form>
  </div>
</section>

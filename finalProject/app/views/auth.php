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
/*
 * auth.php: one template for the four account forms. The controller sets $form to say which one to show:
 * 'login', 'register', 'forgot' or 'reset'.
 * Other values: $values (what the visitor typed), $errors (message per field), $error (general message),
 * $next (page to return to after login), $sent (forgot form done), $token and $valid (reset form).
 */
$sent = $sent ?? false;                                       // defaults so the template never meets an undefined variable
$valid = $valid ?? false;
$token = $token ?? '';
$nextQuery = $next !== '' ? '?next=' . rawurlencode('/' . $next) : ''; // keeps the "return to" page when switching between login and sign-up
?>
<section class="section">
  <div class="container narrow">

  <?php if ($form === 'login'): ?>
    <h1 class="page-title">Log in</h1>
    <?php if ($error): ?><p class="alert alert-error" role="alert"><?= e($error) ?></p><?php endif; ?>
    <form class="form" method="post" action="<?= e(url('login')) ?>">
      <?= Csrf::field() ?><!-- the hidden anti-CSRF token -->
      <input type="hidden" name="next" value="<?= e($next) ?>">
      <?php form_field(['label' => 'Email address', 'name' => 'email', 'type' => 'email', 'value' => $values['email'] ?? '', 'autocomplete' => 'email', 'required' => true]); ?>
      <?php form_field(['label' => 'Password', 'name' => 'password', 'type' => 'password', 'autocomplete' => 'current-password', 'required' => true]); ?>
      <button class="btn btn-primary" type="submit">Log in</button>
    </form>
    <p class="form-links"><a href="<?= e(url('forgot-password')) ?>">Forgot your password?</a></p>
    <p class="form-links">New here? <a href="<?= e(url('register' . $nextQuery)) ?>">Create an account</a>. You can also check out as a guest without one.</p>
    <p class="form-links"><a href="<?= e(url('admin/login')) ?>">Owner or staff login</a></p>

  <?php elseif ($form === 'register'): ?>
    <h1 class="page-title">Create an account</h1>
    <p class="lede">An account lets you see your orders and check out faster. You can still order as a guest.</p>
    <?php if ($error): ?><p class="alert alert-error" role="alert"><?= e($error) ?></p><?php endif; ?>
    <form class="form" method="post" action="<?= e(url('register')) ?>">
      <?= Csrf::field() ?>
      <input type="hidden" name="next" value="<?= e($next) ?>">
      <?php form_field(['label' => 'Full name', 'name' => 'name', 'value' => $values['name'], 'error' => $errors['name'] ?? null, 'autocomplete' => 'name', 'required' => true]); ?>
      <?php form_field(['label' => 'Email address', 'name' => 'email', 'type' => 'email', 'value' => $values['email'], 'error' => $errors['email'] ?? null, 'autocomplete' => 'email', 'required' => true]); ?>
      <?php form_field(['label' => 'Phone number (optional)', 'name' => 'phone', 'type' => 'tel', 'value' => $values['phone'], 'error' => $errors['phone'] ?? null, 'autocomplete' => 'tel']); ?>
      <?php form_field(['label' => 'Password', 'name' => 'password', 'type' => 'password', 'error' => $errors['password'] ?? null, 'autocomplete' => 'new-password', 'hint' => Validator::PASSWORD_HINT, 'maxlength' => Validator::PASSWORD_MAX, 'minlength' => Validator::PASSWORD_MIN, 'required' => true, 'password_rules' => true]); ?>
      <?php form_field(['label' => 'Confirm password', 'name' => 'password_confirm', 'type' => 'password', 'autocomplete' => 'new-password', 'required' => true]); ?>
      <div class="field<?= !empty($errors['privacy']) ? ' has-error' : '' ?>">
        <label class="check">
          <input type="checkbox" name="privacy" value="1"<?= !empty($values['privacy']) ? ' checked' : '' ?> required>
          <span>I have read and agree to the <a href="<?= e(url('privacy')) ?>" target="_blank" rel="noopener">Privacy Notice</a>.</span>
        </label>
        <?php if (!empty($errors['privacy'])): ?><p class="error"><?= e($errors['privacy']) ?></p><?php endif; ?>
      </div>
      <label class="check"><input type="checkbox" name="marketing" value="1"<?= !empty($values['marketing']) ? ' checked' : '' ?>> Email me about new products and restocks (optional)</label>
      <button class="btn btn-primary" type="submit">Create account</button>
    </form>
    <p class="form-links">Already have an account? <a href="<?= e(url('login' . $nextQuery)) ?>">Log in</a></p>

  <?php elseif ($form === 'forgot'): ?>
    <h1 class="page-title">Reset your password</h1>
    <?php if ($error): ?><p class="alert alert-error" role="alert"><?= e($error) ?></p><?php endif; ?>
    <?php if ($sent): ?><!-- the same message whether or not the email has an account -->
      <p class="alert alert-success" role="status">If an account exists for <strong><?= e($values['email']) ?></strong>, we have sent a link to reset the password. It works for 60 minutes. Check your spam folder if you do not see it.</p>
      <p><a href="<?= e(url('login')) ?>">Back to log in</a></p>
    <?php else: ?>
      <p class="lede">Enter your email address and we will send you a link to choose a new password.</p>
      <form class="form" method="post" action="<?= e(url('forgot-password')) ?>">
        <?= Csrf::field() ?>
        <?php form_field(['label' => 'Email address', 'name' => 'email', 'type' => 'email', 'value' => $values['email'], 'error' => $errors['email'] ?? null, 'autocomplete' => 'email', 'required' => true]); ?>
        <button class="btn btn-primary" type="submit">Send reset link</button>
      </form>
    <?php endif; ?>

  <?php elseif ($form === 'reset'): ?>
    <h1 class="page-title">Choose a new password</h1>
    <?php if (!$valid): ?><!-- the link was used, has expired, or never existed -->
      <p class="alert alert-error" role="alert">This reset link is not valid, or it has expired.</p>
      <p><a class="btn btn-primary" href="<?= e(url('forgot-password')) ?>">Get a new link</a></p>
    <?php else: ?>
      <form class="form" method="post" action="<?= e(url('reset-password')) ?>">
        <?= Csrf::field() ?>
        <input type="hidden" name="token" value="<?= e($token) ?>">
        <?php form_field(['label' => 'New password', 'name' => 'password', 'type' => 'password', 'error' => $errors['password'] ?? null, 'autocomplete' => 'new-password', 'hint' => Validator::PASSWORD_HINT, 'maxlength' => Validator::PASSWORD_MAX, 'minlength' => Validator::PASSWORD_MIN, 'required' => true, 'password_rules' => true]); ?>
        <?php form_field(['label' => 'Confirm new password', 'name' => 'password_confirm', 'type' => 'password', 'autocomplete' => 'new-password', 'required' => true]); ?>
        <button class="btn btn-primary" type="submit">Save new password</button>
      </form>
    <?php endif; ?>
  <?php endif; ?>

  </div>
</section>

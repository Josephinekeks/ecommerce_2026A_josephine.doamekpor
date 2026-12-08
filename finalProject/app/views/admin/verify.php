<?php /* Admin login step 2: email MFA verification code. */ ?>
<section class="section">
  <div class="container narrow">
    <h1 class="page-title">Verify your login</h1>
    <p class="lede">Input verification digits sent to your email. The code expires in 10 minutes.</p>
    <?php if (!empty($error)): ?><p class="alert alert-error" role="alert"><?= e($error) ?></p><?php endif; ?>
    <form class="form" method="post" action="<?= e(url('admin/verify')) ?>">
      <?= Csrf::field() ?>
      <?php form_field(['label' => 'Verification code', 'name' => 'code', 'type' => 'text', 'autocomplete' => 'one-time-code', 'maxlength' => 6, 'required' => true]); ?>
      <button class="btn btn-primary" type="submit">Verify and continue</button>
    </form>
    <p class="form-links"><a href="<?= e(url('admin/login')) ?>">Start over</a></p>
  </div>
</section>

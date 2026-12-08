<?php /* Friendly error page. Data from abort(): $code, $heading and $message. */ ?>
<section class="section">
  <div class="container narrow">
    <h1 class="page-title"><?= e($heading) ?></h1>
    <p class="lede"><?= e($message) ?></p>
    <p><a class="btn btn-primary" href="<?= e(url('shop')) ?>">Browse products</a></p>
  </div>
</section>

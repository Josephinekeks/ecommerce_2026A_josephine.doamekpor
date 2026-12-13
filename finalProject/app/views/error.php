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
<?php /* Friendly error page. Data from abort(): $code, $heading and $message. */ ?>
<section class="section">
  <div class="container narrow">
    <h1 class="page-title"><?= e($heading) ?></h1>
    <p class="lede"><?= e($message) ?></p>
    <p><a class="btn btn-primary" href="<?= e(url('shop')) ?>">Browse products</a></p>
  </div>
</section>

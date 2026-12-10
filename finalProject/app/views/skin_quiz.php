<?php
/* Skin quiz page. Data from ShopController::skinQuiz(): $attributes, $answers, $error, $result (null until submitted). */
$checked = static fn (bool $on): string => $on ? ' checked' : ''; // prints " checked" so a ticked answer stays ticked
?>
<section class="section">
  <div class="container quiz">
    <h1 class="page-title">Skin quiz</h1>
    <p class="lede">Answer four short questions and we will suggest a simple routine from products in stock. It takes about a minute.</p>

    <?php if ($error): ?><p class="alert alert-error" role="alert"><?= e($error) ?></p><?php endif; ?>

    <form class="quiz-form" method="get" action="<?= e(url('skin-quiz')) ?>">
      <!-- 1. Skin type: exactly one -->
      <fieldset class="quiz-group">
        <legend>1. What is your skin type?</legend>
        <?php foreach ($attributes['skin_type'] as $a): ?>
          <label class="check"><input type="radio" name="skin" value="<?= e($a['slug']) ?>" required<?= $checked($answers['skin'] === $a['slug']) ?>> <span><?= e($a['name']) ?></span></label>
        <?php endforeach; ?>
      </fieldset>

      <!-- 2. Concerns: up to MAX_CONCERNS (the server keeps only the first three) -->
      <fieldset class="quiz-group">
        <legend>2. What would you like help with? <span class="hint">Choose up to <?= SkinQuiz::MAX_CONCERNS ?>, or none.</span></legend>
        <?php foreach ($attributes['concern'] as $a): ?>
          <label class="check"><input type="checkbox" name="concerns[]" value="<?= e($a['slug']) ?>"<?= $checked(in_array($a['slug'], $answers['concerns'], true)) ?>> <span><?= e($a['name']) ?></span></label>
        <?php endforeach; ?>
      </fieldset>

      <!-- 3. Goal: optional, one -->
      <fieldset class="quiz-group">
        <legend>3. What is your main goal? <span class="hint">Optional.</span></legend>
        <label class="check"><input type="radio" name="goal" value=""<?= $checked($answers['goal'] === '') ?>> <span>No particular goal</span></label>
        <?php foreach ($attributes['goal'] as $a): ?>
          <label class="check"><input type="radio" name="goal" value="<?= e($a['slug']) ?>"<?= $checked($answers['goal'] === $a['slug']) ?>> <span><?= e($a['name']) ?></span></label>
        <?php endforeach; ?>
      </fieldset>

      <!-- 4. Allergies and ingredients to avoid -->
      <fieldset class="quiz-group">
        <legend>4. Anything you react to or want to avoid? <span class="hint">We will never suggest products that contain it.</span></legend>
        <?php foreach ($attributes['ingredient_flag'] as $a): ?>
          <label class="check"><input type="checkbox" name="avoid[]" value="<?= e($a['slug']) ?>"<?= $checked(in_array($a['slug'], $answers['avoid'], true)) ?>> <span><?= e(ucfirst(str_replace('Contains ', '', $a['name']))) ?></span></label>
        <?php endforeach; ?>
        <label class="check"><input type="checkbox" name="pregnant" value="1"<?= $checked($answers['pregnant']) ?>> <span>I am pregnant or breastfeeding</span></label>
      </fieldset>

      <button class="btn btn-primary" type="submit">Show my routine</button>
    </form>

    <?php if ($result !== null): ?>
      <div class="quiz-result section-gap" id="routine">
        <h2 class="page-title">Your routine</h2>
        <?php if ($result['avoided']): ?>
          <p class="note">Every product below is free from: <?= e(implode(', ', $result['avoided'])) ?>.</p>
        <?php endif; ?>

        <?php foreach ($result['steps'] as $step): ?>
          <div class="summary-card section-gap">
            <h3 class="small-title"><?= e($step['title']) ?></h3>
            <?php if (!$step['products']): ?>
              <p class="note">We have nothing in stock that fits your answers for this step right now. Ask us on WhatsApp for advice.</p>
            <?php else: ?>
              <ul class="summary-list dash-list">
                <?php foreach ($step['products'] as $p): ?>
                  <li>
                    <span>
                      <a href="<?= e(url('product/' . $p['slug'])) ?>"><strong><?= e($p['name']) ?></strong></a><br>
                      <small class="note">Why: <?= e(implode(' · ', $p['reasons'])) ?></small>
                    </span>
                    <span>From <?= e(money($p['price_from'])) ?></span>
                  </li>
                <?php endforeach; ?>
              </ul>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>

        <?php if ($result['notes']): ?>
          <div class="summary-card section-gap">
            <h3 class="small-title">Good to know</h3>
            <ul class="tips">
              <?php foreach ($result['notes'] as $note): ?><li><?= e($note) ?></li><?php endforeach; ?>
            </ul>
          </div>
        <?php endif; ?>

        <p class="note section-gap">This is a product suggestion, not medical advice. Patch-test anything new on a small area first, and see a doctor about skin conditions that worry you.</p>
        <p class="bag-summary-actions">
          <button class="btn btn-quiet" type="button" data-share data-url="<?= e(url('skin-quiz?' . http_build_query(array_filter($answers)))) ?>" data-title="My Pamfet Glow skin routine">Share my routine</button>
          <a class="btn btn-quiet" href="<?= e(whatsapp_link('Hello Pamfet Glow, I took the skin quiz and have a question about my routine.')) ?>" rel="noopener">Ask on WhatsApp</a>
        </p>
        <p class="share-status" role="status" aria-live="polite" data-share-status></p>
      </div>
    <?php endif; ?>
  </div>
</section>

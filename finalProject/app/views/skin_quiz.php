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
/* Skin quiz page. Data from ShopController::skinQuiz(): $attributes, $answers, $error, $result (null until submitted).
   With JavaScript the quiz shows one question at a time with a progress bar (script.js, part 8).
   Without JavaScript every question is shown at once and the form still works. */
$checked = static fn (bool $on): string => $on ? ' checked' : ''; // prints " checked" so a ticked answer stays ticked
// a short line under each answer card; an answer that is not in this list simply has no line
$describe = [
    'oily' => 'Shiny by midday, pores easy to see.',
    'dry' => 'Feels tight, can flake or look dull.',
    'combination' => 'Oily T-zone, normal or dry cheeks.',
    'normal' => 'Comfortable most days, few problems.',
    'sensitive' => 'Stings, itches or reddens easily.',
    'acne' => 'Pimples, blackheads or bumps.',
    'dark-spots' => 'Marks left after pimples or sun.',
    'dryness' => 'Rough patches that need moisture.',
    'dullness' => 'Skin that looks tired, not glowing.',
];
$totalSteps = 4;
?>
<section class="section">
  <div class="container quiz">
    <h1 class="page-title">Skin quiz</h1>
    <p class="lede">Answer four short questions and we will suggest a simple routine from products in stock. It takes about a minute.</p>

    <?php if ($error): ?><p class="alert alert-error" role="alert"><?= e($error) ?></p><?php endif; ?>

    <!-- Once a result is shown, the questions fold away under "Change my answers" -->
    <?php if ($result !== null): ?><details class="quiz-again"><summary>Change my answers</summary><?php endif; ?>

    <form class="quiz-form" method="get" action="<?= e(url('skin-quiz')) ?>"<?= $result === null ? ' data-quiz' : '' ?>>
      <!-- Progress: script.js shows it and moves the bar. <progress> needs no inline style, so it is allowed by our CSP. -->
      <div class="quiz-progress" data-quiz-progress hidden>
        <p class="quiz-count" aria-live="polite">Question <span data-quiz-now>1</span> of <?= $totalSteps ?></p>
        <progress max="<?= $totalSteps ?>" value="1" data-quiz-bar>Question 1 of <?= $totalSteps ?></progress>
      </div>

      <!-- 1. Skin type: exactly one -->
      <fieldset class="quiz-group" data-quiz-step data-quiz-required="skin">
        <legend>What is your skin type?</legend>
        <div class="option-grid">
          <?php foreach ($attributes['skin_type'] as $a): ?>
            <label class="option"><input type="radio" name="skin" value="<?= e($a['slug']) ?>" required<?= $checked($answers['skin'] === $a['slug']) ?>>
              <span class="option-title"><?= e($a['name']) ?></span>
              <?php if (isset($describe[$a['slug']])): ?><span class="option-text"><?= e($describe[$a['slug']]) ?></span><?php endif; ?>
            </label>
          <?php endforeach; ?>
        </div>
      </fieldset>

      <!-- 2. Concerns: up to MAX_CONCERNS (the server checks this again) -->
      <fieldset class="quiz-group" data-quiz-step data-quiz-max="<?= SkinQuiz::MAX_CONCERNS ?>">
        <legend>What would you like help with? <span class="hint">Choose up to <?= SkinQuiz::MAX_CONCERNS ?>, or none.</span></legend>
        <div class="option-grid">
          <?php foreach ($attributes['concern'] as $a): ?>
            <label class="option"><input type="checkbox" name="concerns[]" value="<?= e($a['slug']) ?>"<?= $checked(in_array($a['slug'], $answers['concerns'], true)) ?>>
              <span class="option-title"><?= e($a['name']) ?></span>
              <?php if (isset($describe[$a['slug']])): ?><span class="option-text"><?= e($describe[$a['slug']]) ?></span><?php endif; ?>
            </label>
          <?php endforeach; ?>
        </div>
      </fieldset>

      <!-- 3. Goal: optional, one. "No particular goal" has a dashed border, like a "not sure" answer. -->
      <fieldset class="quiz-group" data-quiz-step>
        <legend>What is your main goal? <span class="hint">Optional.</span></legend>
        <div class="option-grid">
          <?php foreach ($attributes['goal'] as $a): ?>
            <label class="option"><input type="radio" name="goal" value="<?= e($a['slug']) ?>"<?= $checked($answers['goal'] === $a['slug']) ?>>
              <span class="option-title"><?= e($a['name']) ?></span>
            </label>
          <?php endforeach; ?>
          <label class="option option-unsure"><input type="radio" name="goal" value=""<?= $checked($answers['goal'] === '') ?>>
            <span class="option-title">Not sure</span><span class="option-text">No particular goal. We will go by your skin type.</span>
          </label>
        </div>
      </fieldset>

      <!-- 4. Allergies and ingredients to avoid -->
      <fieldset class="quiz-group" data-quiz-step>
        <legend>Anything you react to or want to avoid? <span class="hint">We will never suggest products that contain it. Skip if none.</span></legend>
        <div class="option-grid">
          <?php foreach ($attributes['ingredient_flag'] as $a): ?>
            <label class="option"><input type="checkbox" name="avoid[]" value="<?= e($a['slug']) ?>"<?= $checked(in_array($a['slug'], $answers['avoid'], true)) ?>>
              <span class="option-title"><?= e(ucfirst(str_replace('Contains ', '', $a['name']))) ?></span>
            </label>
          <?php endforeach; ?>
          <label class="option"><input type="checkbox" name="pregnant" value="1"<?= $checked($answers['pregnant']) ?>>
            <span class="option-title">Pregnant or breastfeeding</span><span class="option-text">We leave out retinoids.</span>
          </label>
        </div>
      </fieldset>

      <!-- The message area for "please choose your skin type" and similar; screen readers read it out -->
      <p class="error quiz-error" role="alert" data-quiz-error hidden></p>

      <div class="quiz-actions">
        <button class="btn btn-quiet" type="button" data-quiz-back hidden>Back</button>
        <button class="btn btn-primary quiz-next" type="button" data-quiz-next hidden>Continue</button>
        <button class="btn btn-primary quiz-next" type="submit" data-quiz-submit>Show my routine</button>
      </div>
      <p class="note quiz-disclaimer">A product suggestion, not medical advice.</p>
    </form>

    <?php if ($result !== null): ?></details><?php endif; ?>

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

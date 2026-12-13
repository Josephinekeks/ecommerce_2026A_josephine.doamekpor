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
/* Product page. Data from ShopController::product(): $product and $variants. */
$image = product_image($product['image_path']);               // the photo link, or null
$anyAvailable = (bool) array_filter($variants, fn ($v) => (int) $v['available_qty'] > 0); // is at least one size or shade in stock?
$shareUrl = url('product/' . $product['slug']);               // the link people share
$ask = 'Hello Pamfet Glow, I have a question about ' . $product['name'] . ' ' . $shareUrl; // the ready-typed WhatsApp message
?>
<section class="section">
  <div class="container product">
    <!-- Photo, or the first letter of the name when there is no photo yet -->
    <div class="product-media" data-reveal>
      <?php if ($image): ?>
        <img src="<?= e($image) ?>" alt="<?= e($product['name']) ?>" width="600" height="750">
      <?php else: ?>
        <span class="card-initial" aria-hidden="true"><?= e(mb_substr((string) $product['name'], 0, 1)) ?></span>
      <?php endif; ?>
    </div>

    <div class="product-body">
      <p class="card-brand" data-reveal><a href="<?= e(url('shop?category=' . $product['category_slug'])) ?>"><?= e($product['category']) ?></a> · <?= e($product['brand']) ?></p>
      <h1 class="page-title" data-reveal><?= e($product['name']) ?></h1>
      <?php if ($product['description']): ?><p class="lede" data-reveal><?= e($product['description']) ?></p><?php endif; ?>

      <!-- Sizes or shades, each with its own price, stock label and add-to-bag form -->
      <div data-reveal>
        <h2 class="small-title">Options</h2>
        <ul class="variants">
          <?php foreach ($variants as $v):
            $available = (int) $v['available_qty'];
            $state = stock_state($available, (int) $v['low_stock_threshold']);
            $cap = min($available, Bag::MAX_PER_LINE);
            $qtyId = 'add-qty-' . (int) $v['id'];
          ?>
            <li class="variant">
              <span class="variant-label"><?= e($v['label']) ?></span>
              <span class="variant-price"><?= e(money($v['price'])) ?></span>
              <span class="badge badge-<?= e($state['class']) ?>"><?= e($state['label']) ?></span>
              <?php if ($cap > 0): ?>
                <form class="qty-form" method="post" action="<?= e(url('cart/add')) ?>">
                  <?= Csrf::field() ?>
                  <input type="hidden" name="variant_id" value="<?= (int) $v['id'] ?>">
                  <input type="hidden" name="return" value="<?= e('product/' . $product['slug']) ?>">
                  <label for="<?= e($qtyId) ?>">Quantity for <?= e($v['label']) ?></label>
                  <input id="<?= e($qtyId) ?>" name="qty" type="text" inputmode="numeric" pattern="[0-9]*"
                         required maxlength="2" value="1" autocomplete="off" data-max="<?= $cap ?>">
                  <button class="btn btn-primary" type="submit">Add to bag</button>
                </form>
              <?php endif; ?>
            </li>
          <?php endforeach; ?>
        </ul>
      </div>

      <p class="note" data-reveal>
        <?= $anyAvailable
          ? 'Choose a size or shade and add it to your bag. You can check out with an account or as a guest.'
          : 'This product is out of stock right now. Message us to ask when it returns.' ?>
        Delivery is by courier. You pay the courier directly, and their fee depends on your location. It is not added to the product total.
      </p>

      <!-- WhatsApp question and share button (script.js shares the link or copies it) -->
      <div class="actions" data-reveal>
        <a class="btn btn-primary" href="<?= e(whatsapp_link($ask)) ?>" rel="noopener">Ask on WhatsApp</a>
        <button class="btn btn-quiet" type="button" data-share data-url="<?= e($shareUrl) ?>" data-title="<?= e($product['name']) ?>">Share this product</button>
      </div>
      <p class="share-status" role="status" aria-live="polite" data-share-status></p>

      <?php if ($product['ingredients']): ?>
        <details class="detail" data-reveal><summary>Ingredients</summary><p><?= e($product['ingredients']) ?></p></details>
      <?php endif; ?>
      <?php if ($product['how_to_use']): ?>
        <details class="detail" data-reveal><summary>How to use</summary><p><?= e($product['how_to_use']) ?></p></details>
      <?php endif; ?>
    </div>
  </div>
</section>

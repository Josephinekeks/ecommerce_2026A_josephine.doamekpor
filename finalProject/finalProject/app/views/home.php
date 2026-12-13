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
<?php /* Home page. Data from ShopController::home(): $categories and $featured. */ ?>

<!-- Hero: the flyer look. Lilac background, the photo on the right (on top on phones), the slogan and two buttons. -->
<section class="hero">
  <div class="container hero-inner">
    <div class="hero-text">
      <p class="hero-tag" data-reveal><span>I thought you</span> should see this</p>
      <h1 data-reveal>Glow from within, shine from the outside.</h1>
      <p class="hero-sub" data-reveal>Skincare, body care and supplements we trust. See what is in stock, pay with MoMo or card, and get it delivered across Ghana.</p>
      <div class="hero-actions" data-reveal>
        <a class="btn btn-primary" href="<?= e(url('shop')) ?>">Shop all products</a>
        <a class="btn btn-quiet" href="<?= e(url('skin-quiz')) ?>">Take the skin quiz</a>
      </div>
      <?php if ($categories): ?>
        <ul class="chips" data-reveal-group>
          <?php foreach ($categories as $c): ?>
            <li data-reveal><a href="<?= e(url('shop?category=' . $c['slug'])) ?>"><?= e($c['name']) ?></a></li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </div>
    <!-- <picture> gives browsers the small WebP file and older browsers the JPG. alt is empty because the photo is decoration. -->
    <picture class="hero-photo">
      <source srcset="<?= e(asset('img/hero.webp')) ?>" type="image/webp">
      <img src="<?= e(asset('img/hero.jpg')) ?>" alt="" width="854" height="770" fetchpriority="high">
    </picture>
  </div>
</section>

<!-- Latest products -->
<section class="section">
  <div class="container">
    <div class="section-head" data-reveal>
      <h2>Latest products</h2>
      <a class="text-link" href="<?= e(url('shop')) ?>">Shop all products</a>
    </div>
    <?php if ($featured): ?>
      <ul class="grid" data-reveal-group>
        <?php foreach ($featured as $p) { product_card($p); } ?><!-- one card per product, drawn by the reusable function -->
      </ul>
    <?php else: ?>
      <p class="empty">Products are being added. Check back soon, or message us on WhatsApp to ask what is available.</p>
    <?php endif; ?>
  </div>
</section>

<!-- Reasons to trust the shop -->
<section class="section section-tint">
  <div class="container trust" data-reveal-group>
    <div data-reveal>
      <h2 class="trust-title">Expiry dates checked</h2>
      <p>Every product is checked for its expiry date before it ships.</p>
    </div>
    <div data-reveal>
      <h2 class="trust-title">Pay with MoMo or card</h2>
      <p>Secure checkout through Paystack, with confirmation as soon as your payment goes through.</p>
    </div>
    <div data-reveal>
      <h2 class="trust-title">Delivery or pickup</h2>
      <p>A courier delivers across Ghana and you pay the courier directly, so their fee is not added at checkout. Returns and exchanges within 48 hours of dispatch.</p>
    </div>
  </div>
</section>

<!-- Invitation to chat on WhatsApp -->
<section class="section">
  <div class="container cta" data-reveal>
    <h2>Not sure what to pick?</h2>
    <p>Tell us about your skin and we will point you to the right products.</p>
    <a class="btn btn-primary" href="<?= e(whatsapp_link('Hello Pamfet Glow, can you help me choose a product?')) ?>" rel="noopener">Message us on WhatsApp</a>
  </div>
</section>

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
<?php /* Delivery and Returns Policy page. */ ?>
<section class="section">
  <div class="container narrow prose">
    <h1 class="page-title">Delivery and Returns Policy</h1>
    <p class="lede">Clear information on how orders are delivered across Ghana and how returns or exchanges work.</p>

    <h2>1. Courier delivery across Ghana</h2>
    <ul>
      <li>Orders are dispatched from <?= e(business_location()) ?> via third-party courier services.</li>
      <li><strong>You pay the courier directly</strong> for delivery when your order arrives. Because courier charges depend on your location and are paid directly to the rider or courier service, the website never adds or stores a delivery fee.</li>
      <li>Please enter an active phone number at checkout so the courier can reach you on arrival.</li>
      <li>Once your order is dispatched, we email you the courier name and tracking reference.</li>
    </ul>

    <h2>2. Pickup in Accra</h2>
    <p>You can choose pickup at checkout in <?= e(business_location()) ?>. Pickup orders carry no courier fee. We will contact you as soon as your order is packed and ready.</p>

    <h2>3. Product quality and expiry checks</h2>
    <p>Every product batch is checked by Pamfet Glow Skincare before dispatch, and expired batches are automatically blocked from sale.</p>

    <h2>4. Returns and exchanges (48-hour window)</h2>
    <ul>
      <li>You may request a return or exchange within <strong>48 hours of dispatch</strong> (for pickup orders, 48 hours from when you collect them) if an item arrived damaged, leaking, or incorrect.</li>
      <li>For hygiene and safety reasons, opened or used skincare, body-care, and supplement products cannot be returned unless faulty on arrival.</li>
      <li>To request a return or exchange, open your order page (from your account, or the tracking link in your confirmation email) and use the return form. You can also contact us on <a href="<?= e(whatsapp_link('Hello Pamfet Glow, I need help with a return or exchange.')) ?>" rel="noopener">WhatsApp (<?= e(whatsapp_display()) ?>)</a> with your order reference.</li>
    </ul>
  </div>
</section>

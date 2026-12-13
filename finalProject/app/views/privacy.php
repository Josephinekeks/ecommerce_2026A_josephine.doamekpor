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
<?php /* Privacy Notice page (Ghana Data Protection Act, 2012 - Act 843). */ ?>
<section class="section">
  <div class="container narrow prose">
    <h1 class="page-title">Privacy Notice</h1>
    <p class="lede">How Pamfet Glow Skincare collects, uses, and protects your personal information.</p>

    <h2>1. Who we are</h2>
    <p>This store is operated by Pamfet Glow Skincare (Praise Afefa Tutu), based in <?= e(business_location()) ?>. If you have any question about your personal data, message us on <a href="<?= e(whatsapp_link('Hello Pamfet Glow, I have a privacy question.')) ?>" rel="noopener">WhatsApp (<?= e(whatsapp_display()) ?>)</a>.</p>

    <h2>2. What information we collect</h2>
    <ul>
      <li><strong>When you place an order (guest or account holder):</strong> your name, email address, phone number, fulfilment method (delivery or pickup), and delivery address details where delivery is chosen.</li>
      <li><strong>When you create an account:</strong> your name, email address, optional phone number, an encrypted (hashed) password, and whether you opted into marketing emails.</li>
      <li><strong>Payments:</strong> online payments are handled by Paystack. Pamfet Glow never sees or stores your mobile money PIN or full card details.</li>
      <li><strong>Security logs:</strong> failed login attempts and order verification logs are kept briefly to protect customer accounts and stop fraudulent payments.</li>
    </ul>

    <h2>3. Why we use your information</h2>
    <ul>
      <li>To process your order, confirm your Paystack payment, coordinate courier dispatch or pickup, and send order status emails.</li>
      <li>To manage your customer account, verify your email address, and help you reset your password when requested.</li>
      <li>To send product restock or new-arrival updates <strong>only if you ticked the optional consent box</strong>. You can ask to opt out at any time.</li>
    </ul>

    <h2>4. Who sees your data</h2>
    <p>We do not sell or rent your personal data. Necessary delivery details (your name, phone number, and delivery address) are shared only with the courier delivering your order, and payment verification details are exchanged securely with Paystack.</p>

    <h2>5. How we protect your data</h2>
    <p>Passwords and one-time verification tokens are stored only as cryptographic hashes, forms are protected against cross-site request forgery, and your account orders are accessible only to you and authorised store staff.</p>

    <h2>6. Your rights</h2>
    <p>In line with Ghana's Data Protection Act, 2012 (Act 843), you may ask us to review, correct, or remove your personal contact details or marketing consent by contacting us on WhatsApp.</p>
  </div>
</section>

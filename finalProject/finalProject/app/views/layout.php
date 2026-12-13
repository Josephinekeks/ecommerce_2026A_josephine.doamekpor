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
 * layout.php is the frame around every page: the <head>, the header, the footer and the floating chat button.
 * render() hands it $content (the page's own HTML) and $meta (title, description and so on).
 */
$pageTitle = !empty($meta['title']) ? $meta['title'] . ' | Pamfet Glow' : 'Pamfet Glow Skincare'; // the text on the browser tab
$description = $meta['description'] ?? 'Skincare, body care and supplements, delivered across Ghana.'; // the text search engines show
$canonical = $meta['canonical'] ?? null;                      // the one official address of this page, when I set it
$navCategories = safely(fn () => Catalogue::topCategories(), []); // categories for the menu; if the database fails the menu is just shorter
$footerCategories = safely(fn () => array_slice(Catalogue::allCategories(), 0, 8), []); // categories for the footer
usort($footerCategories, fn ($a, $b) => strcmp($a['name'], $b['name'])); // I sort them A to Z
$footerBrands = safely(fn () => Catalogue::topBrands(), []);   // brands for the footer
$bagCount = cart_count();                                      // the number shown on the bag icon
$account = Auth::customer();                                   // the logged-in customer, or null for a guest
$adminUser = safely(fn () => AdminAuth::user(), null);         // the logged-in owner/staff, if any
$flash = pull_flash();                                         // a one-time message from the previous page, if there is one
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1"><!-- makes the page fit phone screens -->
  <title><?= e($pageTitle) ?></title>
  <meta name="description" content="<?= e($description) ?>">
  <meta name="theme-color" content="#5E1636"><!-- colours the browser bar on phones -->
  <?php if (!empty($meta['noindex'])): ?><meta name="robots" content="noindex"><?php endif; ?><!-- private pages stay out of search engines -->
  <?php if ($canonical): ?><link rel="canonical" href="<?= e($canonical) ?>"><?php endif; ?>
  <!-- Open Graph tags: what Snapchat, WhatsApp and Facebook show when a link to this page is shared -->
  <meta property="og:site_name" content="Pamfet Glow Skincare">
  <meta property="og:type" content="<?= e($meta['og_type'] ?? 'website') ?>">
  <meta property="og:title" content="<?= e($pageTitle) ?>">
  <meta property="og:description" content="<?= e($description) ?>">
  <?php if ($canonical): ?><meta property="og:url" content="<?= e($canonical) ?>"><?php endif; ?>
  <?php if (!empty($meta['image'])): ?><meta property="og:image" content="<?= e($meta['image']) ?>"><?php endif; ?>
  <!-- fonts: Young Serif for headings and Figtree for text, with safe fallbacks if Google Fonts cannot load -->
  <link rel="icon" href="<?= e(asset('img/favicon-64.png')) ?>" type="image/png"><!-- the PG logo on the browser tab -->
  <link rel="apple-touch-icon" href="<?= e(asset('img/apple-touch-icon.png')) ?>"><!-- the icon when someone adds the shop to their phone's home screen -->
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Figtree:wght@400;500;600&family=Young+Serif&display=swap">
  <link rel="stylesheet" href="<?= e(asset('style.css')) ?>"><!-- my own stylesheet -->
  <script src="<?= e(asset('script.js')) ?>"></script><!-- my own script: menu, scroll animation, share button -->
</head>
<body>
  <a class="skip-link" href="#main">Skip to content</a><!-- lets keyboard users jump past the menu -->

  <!-- Contact bar: Snapchat on the left, location and WhatsApp number on the right -->
  <div class="utility">
    <div class="container utility-row">
      <a class="utility-item" href="<?= e(snapchat_link()) ?>" rel="noopener" aria-label="Pamfet Glow on Snapchat"><?= icon('ghost', 20) ?> <span>Snapchat</span></a>
      <div class="utility-info">
        <span class="utility-item"><?= icon('pin', 18) ?> <?= e(business_location()) ?></span>
        <a class="utility-item" href="<?= e(whatsapp_link('Hello Pamfet Glow, I have a question.')) ?>" rel="noopener"><?= icon('phone', 18) ?> <?= e(whatsapp_display()) ?></a>
      </div>
    </div>
  </div>

  <!-- Main header: wordmark, menu, account and bag. It stays at the top while scrolling. -->
  <header class="site-header">
    <div class="container header-row">
      <!-- The owner's PG logo with the name beside it. width and height stop the page jumping while it loads. -->
      <a class="brand" href="<?= e(url('/')) ?>" aria-label="Pamfet Glow Skincare, home">
        <img class="brand-logo" src="<?= e(asset('img/logo-header.png')) ?>" alt="Pamfet Glow" width="208" height="48">
      </a>

      <nav class="main-nav" id="site-nav" aria-label="Main">
        <ul>
          <li><a href="<?= e(url('/')) ?>"<?= nav_attrs('home') ?>>Home</a></li>
          <li><a href="<?= e(url('shop')) ?>"<?= nav_attrs('shop') ?>>Shop</a></li>
          <li><a href="<?= e(url('skin-quiz')) ?>"<?= nav_attrs('quiz') ?>>Skin quiz</a></li>
          <?php if ($navCategories): ?>
          <!-- Dropdown: the categories come from the database -->
          <li class="has-menu" data-menu>
            <button class="menu-btn<?= nav_active('categories') ? ' is-active' : '' ?>" type="button" aria-expanded="false" aria-controls="menu-categories">
              Categories <?= icon('chevron', 16) ?>
            </button>
            <ul class="submenu" id="menu-categories">
              <?php foreach ($navCategories as $c): ?>
                <li><a href="<?= e(url('shop?category=' . $c['slug'])) ?>"><?= e($c['name']) ?></a></li>
              <?php endforeach; ?>
            </ul>
          </li>
          <?php endif; ?>
        </ul>
      </nav>

      <div class="header-actions">
        <!-- Account dropdown: Log in / Create an account -->
        <div class="has-menu header-menu" data-menu>
          <button class="action-btn menu-btn<?= nav_active('account') ? ' is-active' : '' ?>" type="button" aria-expanded="false" aria-controls="menu-account">
            <?= icon('user', 19) ?><span><?= $account ? 'Account' : 'Log in' ?></span><?= icon('chevron', 15) ?>
          </button>
          <ul class="submenu submenu-right" id="menu-account">
            <?php if ($account): ?>
              <li><a href="<?= e(url('account')) ?>">Your account</a></li>
            <?php else: ?>
              <li><a href="<?= e(url('login')) ?>">Log in</a></li>
              <li><a href="<?= e(url('register')) ?>">Create an account</a></li>
            <?php endif; ?>
            <?php if ($adminUser): ?>
              <li><a href="<?= e(url('admin')) ?>">Admin portal</a></li>
            <?php endif; ?>
            <?php if ($account): ?>
              <li>
                <form method="post" action="<?= e(url('logout')) ?>">
                  <?= Csrf::field() ?>
                  <button class="submenu-action" type="submit">Log out</button>
                </form>
              </li>
            <?php endif; ?>
          </ul>
        </div>

        <!-- Bag link with label and inline count pill -->
        <a class="action-btn<?= current_path() === '/cart' ? ' is-active' : '' ?>" href="<?= e(url('cart')) ?>" aria-label="Your bag, <?= $bagCount ?> <?= $bagCount === 1 ? 'item' : 'items' ?>">
          <?= icon('bag', 19) ?><span>Your bag</span><span class="bag-count" aria-hidden="true"><?= $bagCount ?></span>
        </a>

        <!-- Menu button: only shown on small screens, and only when JavaScript is running -->
        <button class="action-btn nav-toggle" type="button" data-nav-toggle aria-expanded="false" aria-controls="site-nav" aria-label="Menu">
          <?= icon('menu', 19) ?><span>Menu</span>
        </button>
      </div>
    </div>
  </header>

  <!-- Search pill on its own row under the header -->
  <div class="search-wrap">
    <div class="container">
      <form class="search-pill" action="<?= e(url('shop')) ?>" method="get" role="search">
        <label class="sr-only" for="header-q">Search products</label>
        <input id="header-q" type="search" name="q" placeholder="Search products" maxlength="80" autocomplete="off">
        <button class="icon-btn" type="submit" aria-label="Search"><?= icon('search', 20) ?></button>
      </form>
    </div>
  </div>

  <!-- One-time message from the previous page, for example "Your account is ready" -->
  <?php if ($flash): ?>
    <div class="container"><p class="alert alert-<?= e($flash['type']) ?>" role="status"><?= e($flash['message']) ?></p></div>
  <?php endif; ?>

  <!-- The page's own content goes here -->
  <main id="main">
    <?= $content ?>
  </main>

  <footer class="site-footer">
    <div class="container footer-grid">
      <!-- Brand blurb and shop button -->
      <div class="footer-brand">
        <p class="footer-wordmark"><img src="<?= e(asset('img/logo-white.png')) ?>" alt="Pamfet Glow" width="180" height="110"></p>
        <p class="footer-about">Skincare, body care and supplements we trust. Every expiry date is checked before an order ships.</p>
        <a class="btn btn-rose" href="<?= e(url('shop')) ?>"><?= icon('bag', 18) ?> Shop all products</a>
      </div>

      <!-- Categories, from the database -->
      <?php if ($footerCategories): ?>
      <div>
        <h2 class="footer-title">Categories</h2>
        <ul class="footer-list">
          <?php foreach ($footerCategories as $c): ?>
            <li><a href="<?= e(url('shop?category=' . $c['slug'])) ?>"><?= e($c['name']) ?></a></li>
          <?php endforeach; ?>
        </ul>
      </div>
      <?php endif; ?>

      <!-- Brands with the most products; each link shows that brand's products in the shop -->
      <?php if ($footerBrands): ?>
      <div>
        <h2 class="footer-title">Brands we stock</h2>
        <ul class="footer-list">
          <?php foreach ($footerBrands as $brand): ?>
            <li><a href="<?= e(url('shop?brand=' . $brand['slug'])) ?>"><?= e($brand['name']) ?></a></li>
          <?php endforeach; ?>
        </ul>
      </div>
      <?php endif; ?>

      <!-- Contact details; the hours line only appears when BUSINESS_HOURS is set in .env -->
      <div>
        <h2 class="footer-title">Contact</h2>
        <ul class="footer-contact">
          <?php if (business_hours() !== ''): ?><li><?= icon('clock', 20) ?> <span><?= e(business_hours()) ?></span></li><?php endif; ?>
          <li><?= icon('pin', 20) ?> <span><?= e(business_location()) ?></span></li>
          <li><?= icon('phone', 20) ?> <a href="<?= e(whatsapp_link('Hello Pamfet Glow, I have a question.')) ?>" rel="noopener"><?= e(whatsapp_display()) ?> (WhatsApp)</a></li>
          <li><?= icon('ghost', 20) ?> <a href="<?= e(snapchat_link()) ?>" rel="noopener">Snapchat: <?= e(snapchat_handle()) ?></a></li>
        </ul>
      </div>
    </div>

    <div class="container footer-base">
      <p>&copy; <?= date('Y') ?> Pamfet Glow Skincare</p>
      <div class="footer-links">
        <a href="<?= e(url('privacy')) ?>">Privacy Notice</a>
        <a href="<?= e(url('delivery-and-returns')) ?>">Delivery &amp; Returns</a>
      </div>
      <p>A courier delivers your order and you pay the courier directly. Returns and exchanges within 48 hours of dispatch.</p>
    </div>
  </footer>

  <!-- Floating WhatsApp button, always reachable -->
  <?php if (!str_starts_with(current_path(), '/admin')): ?><!-- customers only; on admin pages it would cover the order tables -->
  <a class="wa-float" href="<?= e(whatsapp_link('Hello Pamfet Glow, I have a question.')) ?>" rel="noopener">Chat on WhatsApp</a>
  <?php endif; ?>
</body>
</html>

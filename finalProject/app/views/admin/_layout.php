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
 * admin/_layout.php: the frame around every admin page (not the login or code pages).
 * A dark sidebar on the left with the menu, a top bar with "Welcome" and Sign out, then the page itself.
 * On phones the sidebar becomes a bar at the top with a Menu button that opens the links.
 * render() picks this file for admin views; it receives $content (the page) and $admin (the signed-in person).
 */
$adminUser = $admin ?? safely(fn () => AdminAuth::user(), null); // the signed-in owner or staff member
$isOwner = ($adminUser['role'] ?? '') === 'owner';
$firstName = explode(' ', (string) ($adminUser['name'] ?? 'there'))[0]; // "Welcome, Praise"
$flash = pull_flash();                                         // a one-time message from the previous page
$path = current_path();

/* The menu, in groups. 'owner' => true means staff never see that link (the controller also blocks them). */
$menu = [
    'Overview' => [
        ['label' => 'Dashboard', 'path' => '/admin', 'icon' => 'grid', 'exact' => true],
    ],
    'Sales' => [
        ['label' => 'Orders', 'path' => '/admin/orders', 'icon' => 'receipt'],
        ['label' => 'Returns', 'path' => '/admin/returns', 'icon' => 'undo', 'owner' => true],
    ],
    'Catalogue' => [
        ['label' => 'Products & stock', 'path' => '/admin/products', 'icon' => 'box'],
        ['label' => 'Categories', 'path' => '/admin/categories', 'icon' => 'folder', 'owner' => true],
        ['label' => 'Brands', 'path' => '/admin/brands', 'icon' => 'tag', 'owner' => true],
    ],
    'Team' => [
        ['label' => 'Staff', 'path' => '/admin/staff', 'icon' => 'users', 'owner' => true],
    ],
];
/** Is this link the page we are on? The dashboard must match exactly, the others also match their sub-pages. */
$isActive = fn (array $item): bool => !empty($item['exact'])
    ? $path === $item['path']
    : ($path === $item['path'] || str_starts_with($path, $item['path'] . '/'));
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e(!empty($meta['title']) ? $meta['title'] . ' | Pamfet Glow' : 'Admin | Pamfet Glow') ?></title>
  <meta name="robots" content="noindex"><!-- admin pages never appear in search engines -->
  <meta name="theme-color" content="#3A1D2C">
  <link rel="icon" href="<?= e(asset('img/favicon-64.png')) ?>" type="image/png">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Figtree:wght@400;500;600&family=Young+Serif&display=swap">
  <link rel="stylesheet" href="<?= e(asset('style.css')) ?>">
  <script src="<?= e(asset('script.js')) ?>"></script><!-- the same script: it opens the sidebar menu on phones -->
</head>
<body class="admin-body">
  <a class="skip-link" href="#main">Skip to content</a>

  <div class="admin-shell">
    <!-- Sidebar: wordmark, role, and the menu -->
    <aside class="side">
      <div class="side-head">
        <a class="side-brand" href="<?= e(url('admin')) ?>">Pamfet Glow</a>
        <span class="side-role"><?= $isOwner ? 'Owner' : 'Staff' ?> portal</span>
        <!-- Menu button: only shown on phones, and only when JavaScript runs (without it the menu is simply always open) -->
        <button class="side-toggle" type="button" data-nav-toggle aria-expanded="false" aria-controls="site-nav"><?= icon('menu', 20) ?> Menu</button>
      </div>
      <nav class="side-nav" id="site-nav" aria-label="Admin menu">
        <?php foreach ($menu as $group => $items): ?>
          <?php $items = array_filter($items, fn ($item) => $isOwner || empty($item['owner'])); // staff only see their own links ?>
          <?php if (!$items) { continue; } ?>
          <p class="side-group"><?= e($group) ?></p>
          <ul>
            <?php foreach ($items as $item): ?>
              <li>
                <a class="side-link<?= $isActive($item) ? ' is-active' : '' ?>" href="<?= e(url(ltrim($item['path'], '/'))) ?>"<?= $isActive($item) ? ' aria-current="page"' : '' ?>>
                  <?= icon($item['icon'], 19) ?><span><?= e($item['label']) ?></span>
                </a>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endforeach; ?>
        <p class="side-group">Shop</p>
        <ul>
          <li><a class="side-link" href="<?= e(url('')) ?>"><?= icon('store', 19) ?><span>View the shop</span></a></li>
        </ul>
      </nav>
    </aside>

    <div class="admin-main">
      <!-- Top bar: greeting, role and sign out -->
      <header class="topbar">
        <p class="topbar-hello"><span>Welcome, <strong><?= e($firstName) ?></strong></span> <span class="badge badge-in"><?= $isOwner ? 'Owner' : 'Staff' ?></span></p>
        <form method="post" action="<?= e(url('admin/logout')) ?>">
          <?= Csrf::field() ?>
          <button class="btn btn-quiet btn-small" type="submit"><?= icon('logout', 18) ?> Sign out</button>
        </form>
      </header>

      <?php if ($flash): ?>
        <p class="alert alert-<?= e($flash['type']) ?> admin-flash" role="status"><?= e($flash['message']) ?></p>
      <?php endif; ?>

      <main id="main">
        <?= $content ?>
      </main>
    </div>
  </div>
</body>
</html>

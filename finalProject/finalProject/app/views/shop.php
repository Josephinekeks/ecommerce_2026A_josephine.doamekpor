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
/* Shop page. Data from ShopController::shop(): $products, $total, $page, $pages, $q, $category, $categories, $activeCategory,
   $brand, $brands, $activeBrand. A side panel lists categories and brands; each link is a filter. */
$heading = $activeCategory['name'] ?? $activeBrand['name'] ?? ($q !== '' ? 'Results for “' . $q . '”' : 'All products'); // the page heading
if ($activeCategory && $activeBrand) {
    $heading = $activeBrand['name'] . ' · ' . $activeCategory['name'];      // both filters at once
}
/** I build a shop link that keeps the current filters and changes only what I pass in. null removes a filter. */
$shopUrl = function (array $change) use ($q, $category, $brand): string {
    $params = array_merge(['q' => $q, 'category' => $category, 'brand' => $brand, 'page' => null], $change);
    $params = array_filter($params, fn ($v) => $v !== null && $v !== '');   // empty filters stay out of the address
    return url('shop' . ($params ? '?' . http_build_query($params) : ''));
};
// main categories, each followed by its sub-categories, so the list reads like the menu
$mainCategories = array_filter($categories, fn ($c) => $c['parent_id'] === null);
?>
<section class="section">
  <div class="container">
    <h1 class="page-title" data-reveal><?= e($heading) ?></h1>

    <div class="shop-layout">
      <!-- Side panel: filter by category and by brand. On phones the lists scroll sideways as chips. -->
      <aside class="shop-side" aria-label="Filter products">
        <h2 class="side-title">Categories</h2>
        <ul class="filter-list">
          <li><a href="<?= e($shopUrl(['category' => null])) ?>"<?= $category === '' ? ' class="is-active" aria-current="true"' : '' ?>>All categories</a></li>
          <?php foreach ($mainCategories as $main): ?>
            <li><a href="<?= e($shopUrl(['category' => $main['slug']])) ?>"<?= $category === $main['slug'] ? ' class="is-active" aria-current="true"' : '' ?>><?= e($main['name']) ?></a></li>
            <?php foreach ($categories as $sub): ?>
              <?php if ((int) $sub['parent_id'] !== (int) $main['id']) { continue; } ?>
              <li class="filter-sub"><a href="<?= e($shopUrl(['category' => $sub['slug']])) ?>"<?= $category === $sub['slug'] ? ' class="is-active" aria-current="true"' : '' ?>><?= e($sub['name']) ?></a></li>
            <?php endforeach; ?>
          <?php endforeach; ?>
        </ul>

        <?php if ($brands): ?>
          <h2 class="side-title">Brands</h2>
          <ul class="filter-list">
            <li><a href="<?= e($shopUrl(['brand' => null])) ?>"<?= $brand === '' ? ' class="is-active" aria-current="true"' : '' ?>>All brands</a></li>
            <?php foreach ($brands as $b): ?>
              <li><a href="<?= e($shopUrl(['brand' => $b['slug']])) ?>"<?= $brand === $b['slug'] ? ' class="is-active" aria-current="true"' : '' ?>><?= e($b['name']) ?> <span class="count">(<?= (int) $b['product_count'] ?>)</span></a></li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </aside>

      <div class="shop-main">
        <!-- Search inside the current filters; hidden fields keep the chosen category and brand -->
        <form class="filter-bar" action="<?= e(url('shop')) ?>" method="get" role="search" data-reveal>
          <label class="sr-only" for="shop-q">Search products</label>
          <input id="shop-q" type="search" name="q" value="<?= e($q) ?>" placeholder="Search products" maxlength="80">
          <?php if ($category !== ''): ?><input type="hidden" name="category" value="<?= e($category) ?>"><?php endif; ?>
          <?php if ($brand !== ''): ?><input type="hidden" name="brand" value="<?= e($brand) ?>"><?php endif; ?>
          <button class="btn btn-primary" type="submit">Search</button>
        </form>

        <p class="result-count" data-reveal>
          <?= (int) $total ?> <?= $total === 1 ? 'product' : 'products' ?>
          <?php if ($q !== '' || $category !== '' || $brand !== ''): ?> · <a href="<?= e(url('shop')) ?>">Clear filters</a><?php endif; ?>
        </p>

        <?php if ($products): ?>
          <ul class="grid shop-grid" data-reveal-group>
            <?php foreach ($products as $p) { product_card($p); } ?>
          </ul>
          <?php if ($pages > 1): ?><!-- previous and next links, only when there is more than one page -->
            <nav class="pagination" aria-label="Pages" data-reveal>
              <?php if ($page > 1): ?><a href="<?= e($shopUrl(['page' => $page - 1 > 1 ? $page - 1 : null])) ?>" rel="prev">Previous</a><?php endif; ?>
              <span>Page <?= (int) $page ?> of <?= (int) $pages ?></span>
              <?php if ($page < $pages): ?><a href="<?= e($shopUrl(['page' => $page + 1])) ?>" rel="next">Next</a><?php endif; ?>
            </nav>
          <?php endif; ?>
        <?php else: ?>
          <div class="empty" data-reveal>
            <p>No products match. Try a different word, another category or brand, or browse everything.</p>
            <p><a class="btn btn-primary" href="<?= e(url('shop')) ?>">Browse all products</a></p>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</section>

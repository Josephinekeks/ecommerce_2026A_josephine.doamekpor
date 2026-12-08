<?php
/* Shop page. Data from ShopController::shop(): $products, $total, $page, $pages, $q, $category, $categories, $activeCategory. */
$heading = $activeCategory['name'] ?? ($q !== '' ? 'Results for “' . $q . '”' : 'All products'); // the page heading
$pageUrl = fn (int $n): string => url('shop?' . http_build_query(array_filter(['q' => $q, 'category' => $category, 'page' => $n > 1 ? $n : null]))); // builds a link to page $n that keeps the search and category
?>
<section class="section">
  <div class="container">
    <h1 class="page-title" data-reveal><?= e($heading) ?></h1>

    <!-- Search and category filter -->
    <form class="filter-bar" action="<?= e(url('shop')) ?>" method="get" role="search" data-reveal>
      <label class="sr-only" for="shop-q">Search products</label>
      <input id="shop-q" type="search" name="q" value="<?= e($q) ?>" placeholder="Search products" maxlength="80">
      <label class="sr-only" for="shop-cat">Category</label>
      <select id="shop-cat" name="category">
        <option value="">All categories</option>
        <?php foreach ($categories as $c): ?>
          <option value="<?= e($c['slug']) ?>" <?= $c['slug'] === $category ? 'selected' : '' ?>><?= e(($c['parent_id'] ? '– ' : '') . $c['name']) ?></option>
        <?php endforeach; ?>
      </select>
      <button class="btn btn-primary" type="submit">Search</button>
    </form>

    <p class="result-count" data-reveal><?= (int) $total ?> <?= $total === 1 ? 'product' : 'products' ?></p>

    <?php if ($products): ?>
      <ul class="grid" data-reveal-group>
        <?php foreach ($products as $p) { product_card($p); } ?>
      </ul>
      <?php if ($pages > 1): ?><!-- previous and next links, only when there is more than one page -->
        <nav class="pagination" aria-label="Pages" data-reveal>
          <?php if ($page > 1): ?><a href="<?= e($pageUrl($page - 1)) ?>" rel="prev">Previous</a><?php endif; ?>
          <span>Page <?= (int) $page ?> of <?= (int) $pages ?></span>
          <?php if ($page < $pages): ?><a href="<?= e($pageUrl($page + 1)) ?>" rel="next">Next</a><?php endif; ?>
        </nav>
      <?php endif; ?>
    <?php else: ?>
      <div class="empty" data-reveal>
        <p>No products match your search. Try a different word, or browse all products.</p>
        <p><a class="btn btn-primary" href="<?= e(url('shop')) ?>">Browse all products</a></p>
      </div>
    <?php endif; ?>
  </div>
</section>

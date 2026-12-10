<?php /* Shared admin header navigation. Expects $admin. */ ?>
<nav class="admin-bar" aria-label="Admin navigation">
  <div class="admin-links">
        <a class="btn <?= current_path() === '/admin' ? 'btn-primary' : 'btn-quiet' ?>" href="<?= e(url('admin')) ?>">Dashboard</a>
    <a class="btn <?= str_starts_with(current_path(), '/admin/orders') ? 'btn-primary' : 'btn-quiet' ?>" href="<?= e(url('admin/orders')) ?>">Orders</a>
    <a class="btn <?= str_starts_with(current_path(), '/admin/products') ? 'btn-primary' : 'btn-quiet' ?>" href="<?= e(url('admin/products')) ?>">Products &amp; Stock</a>
    <?php if ($admin['role'] === 'owner'): ?>
      <a class="btn <?= str_starts_with(current_path(), '/admin/returns') ? 'btn-primary' : 'btn-quiet' ?>" href="<?= e(url('admin/returns')) ?>">Returns</a>
      <a class="btn <?= str_starts_with(current_path(), '/admin/staff') ? 'btn-primary' : 'btn-quiet' ?>" href="<?= e(url('admin/staff')) ?>">Staff</a>
    <?php endif; ?>
  </div>
  <div class="admin-meta">
    <span class="badge badge-in"><?= e(ucfirst((string) $admin['role'])) ?>: <?= e($admin['name']) ?></span>
    <form method="post" action="<?= e(url('admin/logout')) ?>">
      <?= Csrf::field() ?>
      <button class="btn btn-quiet" type="submit">Log out</button>
    </form>
  </div>
</nav>

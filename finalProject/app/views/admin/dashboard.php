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
/* Admin dashboard. Data from AdminController::home():
   $admin, $isOwner, $summary, $lowStock, $nearExpiry, $daily (owner only), $bestSellers (owner only). */

// ---- the sales chart, worked out here so the HTML below stays simple ----
$maxRevenue = 0.0;
foreach ($daily as $d) {
    $maxRevenue = max($maxRevenue, $d['revenue']);
}
$chartW = 300;                                               // drawing units, not pixels: the SVG stretches to fit any screen
$chartH = 120;
$slot = count($daily) > 0 ? $chartW / count($daily) : $chartW; // the width each day gets
$gap = 2;                                                    // a thin gap between bars so neighbours stay separate
?>
<section class="section">
  <div class="container">
    <h1 class="page-title">Dashboard</h1>

    <!-- 1. Headline numbers. Staff do not see sales money. -->
    <ul class="dash-tiles">
      <?php if ($isOwner): ?>
        <li class="tile"><span class="tile-label">Sales, last <?= Dashboard::SALES_DAYS ?> days</span><strong class="tile-value"><?= e(money($summary['revenue'])) ?></strong></li>
        <li class="tile"><span class="tile-label">Paid orders, last <?= Dashboard::SALES_DAYS ?> days</span><strong class="tile-value"><?= (int) $summary['orders'] ?></strong></li>
      <?php endif; ?>
      <li class="tile"><a href="<?= e(url('admin/orders?status=paid')) ?>"><span class="tile-label">Orders waiting to be packed</span><strong class="tile-value"><?= (int) $summary['to_pack'] ?></strong></a></li>
      <?php if ($isOwner): ?>
        <li class="tile"><a href="<?= e(url('admin/returns')) ?>"><span class="tile-label">Open return requests</span><strong class="tile-value"><?= (int) $summary['open_returns'] ?></strong></a></li>
      <?php endif; ?>
    </ul>

    <div class="dash-grid">
      <!-- 2. Low stock: every size or shade at or below its own low-stock level -->
      <div class="summary-card">
        <h2 class="small-title">Low stock (<?= count($lowStock) ?>)</h2>
        <?php if (!$lowStock): ?>
          <p class="note">Every size and shade is above its low-stock level.</p>
        <?php else: ?>
          <ul class="summary-list dash-list">
            <?php foreach ($lowStock as $row): $left = (int) $row['available_qty']; ?>
              <li>
                <span><a href="<?= e(url('admin/products/' . (int) $row['product_id'])) ?>"><?= e($row['product_name']) ?></a> (<?= e($row['label']) ?>)</span>
                <span class="badge badge-<?= $left === 0 ? 'out' : 'low' ?>"><?= $left === 0 ? 'Sold out' : e($left . ' left') ?></span>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </div>

      <!-- 3. Nearly expired: batches expiring within NEAR_EXPIRY_DAYS, and expired ones that still hold units -->
      <div class="summary-card">
        <h2 class="small-title">Expiring within <?= Dashboard::NEAR_EXPIRY_DAYS ?> days (<?= count($nearExpiry) ?>)</h2>
        <?php if (!$nearExpiry): ?>
          <p class="note">No batch expires in the next <?= Dashboard::NEAR_EXPIRY_DAYS ?> days.</p>
        <?php else: ?>
          <ul class="summary-list dash-list">
            <?php foreach ($nearExpiry as $b): $days = (int) $b['days_left']; ?>
              <li>
                <span>
                  <a href="<?= e(url('admin/products/' . (int) $b['product_id'])) ?>"><?= e($b['product_name']) ?></a> (<?= e($b['label']) ?>)<br>
                  <small class="note"><?= (int) $b['qty_remaining'] ?> units<?= $b['batch_code'] ? ' · batch ' . e($b['batch_code']) : '' ?> · <?= e(date('j M Y', strtotime((string) $b['expiry_date']))) ?></small>
                </span>
                <span class="badge badge-<?= $days < 0 ? 'out' : 'low' ?>"><?= $days < 0 ? 'Expired, write off' : ($days === 0 ? 'Expires today' : e($days . ' days')) ?></span>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </div>
    </div>

    <?php if ($isOwner): ?>
      <!-- 4. Sales chart: one bar per day. Hover a day to see its figures; the table below has every number. -->
      <div class="summary-card section-gap">
        <h2 class="small-title">Sales per day, last <?= Dashboard::SALES_DAYS ?> days</h2>
        <?php if ($maxRevenue <= 0): ?>
          <p class="note">No paid orders in the last <?= Dashboard::SALES_DAYS ?> days yet.</p>
        <?php else: ?>
          <p class="note chart-top">Best day: <?= e(money($maxRevenue)) ?></p>
          <svg class="sales-chart" viewBox="0 0 <?= $chartW ?> <?= $chartH ?>" preserveAspectRatio="none" role="img"
               aria-label="Bar chart of daily sales for the last <?= Dashboard::SALES_DAYS ?> days. The best day was <?= e(money($maxRevenue)) ?>. The table below lists every day.">
            <line class="chart-grid" x1="0" y1="0" x2="<?= $chartW ?>" y2="0" vector-effect="non-scaling-stroke"></line>
            <line class="chart-grid" x1="0" y1="<?= $chartH / 2 ?>" x2="<?= $chartW ?>" y2="<?= $chartH / 2 ?>" vector-effect="non-scaling-stroke"></line>
            <?php foreach ($daily as $i => $d):
              $x = $i * $slot;
              $h = $d['revenue'] > 0 ? max(1.5, $d['revenue'] / $maxRevenue * $chartH) : 0; // a tiny sale still shows as a sliver
              $tip = date('D j M', strtotime($d['date'])) . ': ' . money($d['revenue']) . ', ' . $d['orders'] . ' order' . ($d['orders'] === 1 ? '' : 's');
            ?>
              <g class="chart-day">
                <title><?= e($tip) ?></title><!-- the browser shows this when the mouse rests on the day -->
                <rect class="chart-hit" x="<?= $x ?>" y="0" width="<?= $slot ?>" height="<?= $chartH ?>"></rect>
                <?php if ($h > 0): ?>
                  <rect class="chart-bar" x="<?= $x + $gap / 2 ?>" y="<?= $chartH - $h ?>" width="<?= max(0.5, $slot - $gap) ?>" height="<?= $h ?>"></rect>
                <?php endif; ?>
              </g>
            <?php endforeach; ?>
            <line class="chart-axis" x1="0" y1="<?= $chartH ?>" x2="<?= $chartW ?>" y2="<?= $chartH ?>" vector-effect="non-scaling-stroke"></line>
          </svg>
          <p class="chart-dates"><span><?= e(date('j M', strtotime($daily[0]['date']))) ?></span><span>Today</span></p>

          <details class="detail">
            <summary>Show the daily figures as a table</summary>
            <div class="table-wrap">
              <table class="table">
                <thead><tr><th scope="col">Day</th><th scope="col">Paid orders</th><th scope="col">Sales</th></tr></thead>
                <tbody>
                  <?php foreach (array_reverse($daily) as $d): ?>
                    <tr><td><?= e(date('D j M', strtotime($d['date']))) ?></td><td><?= (int) $d['orders'] ?></td><td><?= e(money($d['revenue'])) ?></td></tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          </details>
        <?php endif; ?>
      </div>

      <!-- 5. Best sellers by units sold -->
      <div class="summary-card section-gap">
        <h2 class="small-title">Best sellers, last <?= Dashboard::SALES_DAYS ?> days</h2>
        <?php if (!$bestSellers): ?>
          <p class="note">Nothing sold yet in this period.</p>
        <?php else: ?>
          <ol class="summary-list dash-list">
            <?php foreach ($bestSellers as $b): ?>
              <li>
                <span><?= e($b['product_name']) ?> (<?= e($b['variant_label']) ?>)</span>
                <span><?= (int) $b['units'] ?> sold · <?= e(money($b['revenue'])) ?></span>
              </li>
            <?php endforeach; ?>
          </ol>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  </div>
</section>

<?php
require __DIR__ . '/inc/bootstrap.php';
$u = require_login(['superadmin', 'admin']);

$month = valid_month($_GET['m'] ?? '') ?? date('Y-m');
$data  = dashboard_data($month);

page_header('Dashboard', 'dashboard');
?>
<div class="dash-head dashboard-heading">
  <div>
    <h1>Client Dashboard</h1>
    <p class="sub">Creator progress and monthly reporting</p>
  </div>
  <?php month_nav($month); ?>
</div>

<section class="kpis" id="kpis" aria-label="Month summary"></section>

<div class="dashboard-workspace">
<section class="creator-directory" aria-labelledby="directory-title">
  <div class="section-h directory-heading">
    <h2 id="directory-title">Creators</h2>
    <span id="creator-count" role="status"></span>
  </div>
<div class="toolbar">
  <label class="search"><?= icon('search') ?><input type="search" id="search" placeholder="Search creators…  ( / )" aria-label="Search creators"></label>
  <div class="tb-right">
    <label class="selectwrap"><span>Sort</span>
      <select id="sort" aria-label="Sort creators">
        <option value="name">Name A–Z</option>
        <option value="progress">Progress</option>
        <option value="rev">Revenue</option>
        <option value="growth">Sub growth</option>
        <option value="updated">Recently updated</option>
      </select>
    </label>
    <div class="seg" role="group" aria-label="View">
      <button type="button" data-view="grid" aria-label="Grid view" title="Grid view"><?= icon('grid') ?></button>
      <button type="button" data-view="list" aria-label="List view" title="List view"><?= icon('list') ?></button>
    </div>
    <a class="btn ghost sm" href="export.php?m=<?= e($month) ?>" aria-label="Download CSV" title="Download this month as CSV"><?= icon('download') ?><span>CSV</span></a>
    <?php if ($u['role'] === 'superadmin'): ?>
      <a class="btn primary sm" href="users.php?new=creator" aria-label="Add creator"><?= icon('plus') ?><span>Add creator</span></a>
    <?php endif; ?>
  </div>
</div>
<div class="chips" id="chips" role="group" aria-label="Filter creators"></div>

<div id="grid"></div>
</section>

<section class="feed-wrap dashboard-activity" aria-labelledby="activity-title">
  <div class="section-h"><h2 id="activity-title"><?= icon('pulse') ?>Recent activity</h2></div>
  <div class="feed" id="feed"></div>
</section>
</div>

<script>window.FL_DASH = <?= js_json([
    'month'      => $month,
    'monthLabel' => month_label($month),
    'monthName'  => month_name($month),
    'prevName'   => month_name(month_shift($month, -1)),
    'role'       => $u['role'],
    'creators'   => $data['cards'],
    'kpi'        => $data['kpi'],
    'phases'     => array_values(array_reduce($data['cards'], function ($all, $card) { foreach ($card['phases'] as $p) $all[$p['key']] = ['key' => $p['key'], 'label' => $p['label']]; return $all; }, [])),
    'feed'       => activity_feed(null, 14),
]) ?>;</script>
<?php page_footer(['dashboard.js']); ?>

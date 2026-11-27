<?php
require __DIR__ . '/inc/bootstrap.php';
$u = require_login(['superadmin', 'admin']);

$month = valid_month($_GET['m'] ?? '') ?? date('Y-m');
$view = $_GET['view'] ?? '';
if (!in_array($view, ['creators', 'activity'], true)) $view = 'dashboard';
$monthQuery = 'm=' . $month;
$title = ['dashboard' => 'Client Dashboard', 'creators' => 'All Creators', 'activity' => 'Recent Activity'][$view];
$data = $view === 'activity' ? null : dashboard_data($month);
$feed = $view === 'activity' ? activity_feed(null, 50) : [];

page_header($title, $view, false, $month);
?>
<div class="dash-head dashboard-heading <?= $view === 'dashboard' ? 'overview-heading' : '' ?>">
  <div>
    <h1><?= e($title) ?></h1>
    <p class="sub"><?= match ($view) {
        'creators' => 'Review creator roadmaps and monthly numbers.',
        'activity' => 'Updates from creators and your team across all months.',
        default => 'Creator progress and monthly reporting.',
    } ?></p>
  </div>
  <?php if ($view !== 'activity') month_nav($month, $view === 'creators' ? ['view' => $view] : []); ?>
</div>

<?php if ($view === 'dashboard'):
    $pending = array_values(array_filter($data['cards'], fn($card) => $card['active'] && !$card['logged']));
    $topCreators = array_values(array_filter($data['cards'], fn($card) => $card['active']));
    usort($topCreators, fn($a, $b) => ($b['overall'] <=> $a['overall'])
        ?: (($b['rev'] ?? -1) <=> ($a['rev'] ?? -1))
        ?: strcasecmp($a['name'], $b['name']));
    $kpi = $data['kpi'];
    $rate = $kpi['active'] ? round($kpi['logged'] / $kpi['active'] * 100) : 0;
?>
<section class="kpis overview-kpis" id="kpis" aria-label="Month summary"></section>
<section class="top-creators" aria-labelledby="top-creators-title">
  <div class="overview-panel-heading">
    <div><h2 id="top-creators-title">Top Creators</h2><p class="sub">Ranked by roadmap progress for <?= e(month_name($month)) ?>.</p></div>
    <a class="btn ghost sm" href="dashboard.php?view=creators&amp;<?= e($monthQuery) ?>">All Creators <?= icon('arrow') ?></a>
  </div>
  <?php if (!$topCreators): ?><p class="empty">No active creators yet.</p><?php else: ?>
  <ol class="top-creators-grid">
    <?php foreach (array_slice($topCreators, 0, 4) as $rank => $card):
        $progress = (int)$card['overall'];
    ?>
    <li><a class="panel top-creator" href="<?= e($card['url']) ?>&amp;view=monthly">
      <span class="top-creator-head">
        <?= avatar($card, 'lg') ?>
        <span class="top-creator-rank">#<?= $rank + 1 ?></span>
      </span>
      <span class="top-creator-name"><strong><?= e($card['name']) ?></strong>
        <?php if ($card['handle'] || $card['niche']): ?>
        <small><?= e(implode(' · ', array_filter([$card['handle'], $card['niche']]))) ?></small>
        <?php endif; ?>
      </span>
      <span class="top-creator-progress"><span><?= e($card['current']['label']) ?></span><strong><?= $progress ?>%</strong></span>
      <span class="top-creator-track" aria-hidden="true"><span style="width:<?= $progress ?>%"></span></span>
      <span class="top-creator-link">Open tracker <?= icon('arrow') ?></span>
    </a></li>
    <?php endforeach; ?>
  </ol>
  <?php endif; ?>
</section>
<div class="overview-panels">
  <section class="panel overview-attention" aria-labelledby="attention-title">
    <div class="overview-panel-heading">
      <div><h2 id="attention-title">Needs an update</h2><p class="sub"><?= count($pending) ?> <?= count($pending) === 1 ? 'creator has' : 'creators have' ?> yet to log <?= e(month_name($month)) ?> numbers.</p></div>
      <?php if ($pending): ?><a class="btn ghost sm" href="dashboard.php?view=creators&amp;filter=needs&amp;<?= e($monthQuery) ?>">View all <?= icon('arrow') ?></a><?php endif; ?>
    </div>
    <?php if ($pending): ?>
    <ul class="attention-list">
      <?php foreach (array_slice($pending, 0, 5) as $card): ?>
      <li><a href="<?= e($card['url']) ?>&amp;view=monthly#numbers">
        <?= avatar($card, 'sm') ?>
        <span><strong><?= e($card['name']) ?></strong><?php if ($card['niche']): ?><small><?= e($card['niche']) ?></small><?php endif; ?></span>
        <?= icon('arrow') ?>
      </a></li>
      <?php endforeach; ?>
    </ul>
    <?php else: ?><p class="empty"><?= $kpi['active'] ? 'All active creators have logged their numbers.' : 'No active creators yet.' ?></p><?php endif; ?>
  </section>
  <section class="panel overview-reporting" aria-labelledby="reporting-title">
    <div class="overview-panel-heading"><div><h2 id="reporting-title">Reporting coverage</h2><p class="sub"><?= e(month_label($month)) ?></p></div></div>
    <p class="coverage-value"><?= $rate ?><small>%</small></p>
    <meter min="0" max="100" value="<?= $rate ?>" aria-label="Reporting coverage"><?= $rate ?>%</meter>
    <p class="sub"><?= $kpi['logged'] ?> of <?= $kpi['active'] ?> active creators logged</p>
    <div class="overview-actions">
      <a class="btn primary" href="dashboard.php?view=creators&amp;<?= e($monthQuery) ?>"><?= icon('users') ?> All Creators</a>
      <a class="btn" href="export.php?<?= e($monthQuery) ?>"><?= icon('download') ?> Download CSV</a>
    </div>
  </section>
</div>
<?php elseif ($view === 'creators'): ?>
<section class="creator-directory" aria-label="Creator directory">
  <div class="section-h directory-heading">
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

<?php else: ?>
<section class="activity-timeline" aria-label="Recent tracker updates">
  <?php if (!$feed): ?><p class="empty small">No recent activity yet.</p><?php else: ?>
  <ol class="feed">
    <?php foreach ($feed as $item): ?>
    <li class="fi">
      <span class="activity-marker" aria-hidden="true"><?= icon('pulse') ?></span>
      <div class="ft"><strong><?= e($item['actor']) ?></strong> <?= e($item['text']) ?>
        <?php if (!$item['self']): ?> for <?php endif; ?>
        <?php if (!$item['self'] || $item['month']): ?>
        <a href="creator.php?id=<?= (int)$item['creatorId'] ?><?= $item['month'] ? '&amp;view=monthly&amp;m=' . e($item['month']) : '' ?>"><?= e($item['self'] ? 'Open tracker' : $item['creator']) ?></a>
        <?php endif; ?>
      </div>
      <span class="fa"><?= e($item['ago']) ?></span>
    </li>
    <?php endforeach; ?>
  </ol>
  <?php endif; ?>
</section>
<?php endif; ?>

<?php if ($data): ?>
<script>window.FL_DASH = <?= js_json([
    'month' => $month,
    'monthName' => month_name($month),
    'prevName' => month_name(month_shift($month, -1)),
    'role' => $u['role'],
    'creators' => $view === 'creators' ? $data['cards'] : [],
    'kpi' => $data['kpi'],
    'phases' => $view === 'creators' ? array_values(array_reduce($data['cards'], function ($all, $card) {
        foreach ($card['phases'] as $phase) $all[$phase['key']] = ['key' => $phase['key'], 'label' => $phase['label']];
        return $all;
    }, [])) : [],
]) ?>;</script>
<?php endif; page_footer($data ? ['dashboard.js'] : []); ?>

<?php
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/ta-toolkit-layout.php';
$user = require_login(['superadmin', 'admin']);
if (!personal_accounts_mode()) redirect(home_for($user));
if ($user['role'] !== 'superadmin' && !ta_toolkit_has_access($user)) {
    http_response_code(403);
    exit('TA Toolkit is restricted to the configured viewer.');
}
header('Cache-Control: private, no-store');
$section = ta_toolkit_section($_GET['section'] ?? null);
[$label, , $original] = TA_TOOLKIT_SECTIONS[$section];
$sourcePage = $_GET['page'] ?? '';
if (is_string($sourcePage) && preg_match('/^[a-z][a-z0-9-]{0,79}$/D', $sourcePage) && empty($_GET['classic'])) {
    $original = $sourcePage;
    $label = 'TA Toolkit';
    foreach (TA_TOOLKIT_SECTIONS as $key => [$sourceLabel, , $sourceRoute]) {
        if ($sourceRoute === $sourcePage) {
            $section = $key;
            $label = $sourceLabel;
            break;
        }
    }
}
// The embedded source interface supplies its own current navigation and views.
if (ta_toolkit_has_access($user) && $section !== 'tools' && empty($_GET['classic'])) {
    page_header($label . ' · TA Toolkit', 'toolkit-' . $section);
    $embedUrl = ta_toolkit_embed_url($original);
    ?>
    <div class="personal ta-toolkit-live">
      <div class="ta-toolkit-live-bar">
        <a class="btn sm" href="<?= e(ta_toolkit_original($original)) ?>" target="_blank" rel="noopener noreferrer">Open TA Toolkit <?= icon('external') ?></a>
        <?php if (TA_TOOLKIT_SECTIONS[$section][2] === $original): ?><a class="btn sm" href="<?= e(ta_toolkit_href($section, ['classic'=>1])) ?>">Dashboard summary</a><?php endif; ?>
      </div>
      <iframe id="ta-toolkit-frame" title="Live TA Toolkit" data-src="<?= e($embedUrl) ?>" referrerpolicy="no-referrer" sandbox="allow-scripts allow-same-origin allow-popups allow-popups-to-escape-sandbox"></iframe>
    </div>
    <?php
    page_footer(['ta-toolkit-live.js']);
    exit;
}
$isPeriod = in_array($section, ['social-overview', 'publishing', 'published', 'reports', 'customers'], true);
$isSearchable = in_array($section, ['customers', 'activity'], true);
$month = is_string($_GET['month'] ?? null) ? valid_month($_GET['month']) : null;
$month ??= date('Y-m');
$search = is_string($_GET['q'] ?? null) ? mb_substr(trim($_GET['q']), 0, 120) : '';
$page = max(0, min(10000, filter_var($_GET['page'] ?? null, FILTER_VALIDATE_INT) ?: 0));
$days = ($_GET['days'] ?? '') === '7' ? 7 : 30;
$params = [];
if ($isPeriod) $params['month'] = $month;
if ($isSearchable && $search !== '') $params['q'] = $search;
if ($isSearchable && $page) $params['page'] = $page;

$payload = null;
$error = null;
if ($section !== 'tools' && ta_toolkit_has_access($user)) {
    if (($_GET['refresh'] ?? '') === '1') unset($_SESSION['ta_toolkit_cache']);
    try {
        $payload = ta_toolkit_fetch($section, $params, $user);
    } catch (RuntimeException $failure) {
        $error = $failure->getMessage();
    }
}

page_header($label . ' · TA Toolkit', 'toolkit-' . $section);
?>
<div class="personal toolkit-page ta-toolkit-brand<?= $section === 'audience' ? ' toolkit-audience' : '' ?>">
  <header class="personal-heading">
    <div><div class="module-wordmark ta-wordmark"><img src="assets/module-brands/ta-toolkit.svg?v=<?= FL_VERSION ?>" width="64" height="37" alt="TA"><span>Toolkit</span></div><h1><?= e($label) ?></h1><?php if ($section === 'audience'): ?><p>Follower and subscriber counts from connected profiles.</p><?php endif; ?></div>
    <div class="personal-heading-actions"><a class="btn primary" href="<?= e(ta_toolkit_original($original)) ?>" target="_blank" rel="noopener noreferrer">Open TA Toolkit <?= icon('external') ?></a></div>
  </header>

  <?php if ($section === 'tools'): ?>
    <div class="toolkit-tools">
      <?php foreach ([
          ['Workspace profile','Manage profile and password','profile','user'],
          ['Team','Manage members and assignments','team','users'],
          ['Roles & permissions','Manage access levels','roles','key'],
          ['Platforms & templates','Edit platforms, posting slots and templates','platforms','layers'],
          ['Backup & import','Open Toolkit’s import and export tools','data','download'],
          ['Apify','Manage the Toolkit’s provider connection','apify','settings'],
      ] as [$title, $description, $destination, $glyph]): ?>
        <a class="panel" href="<?= e(ta_toolkit_original($destination)) ?>" target="_blank" rel="noopener noreferrer"><?= icon($glyph) ?><div><strong><?= e($title) ?></strong><small><?= e($description) ?></small></div><?= icon('external') ?></a>
      <?php endforeach; ?>
    </div>
  <?php elseif (!$payload): ?>
    <section class="panel personal-analytics toolkit-table">
      <div class="personal-panel-heading"><h2>TA Toolkit connection</h2></div>
      <div class="personal-empty"><?= icon('layers') ?><strong><?= e($error ?? 'This Master Dashboard account is not linked to TA Toolkit.') ?></strong>
        <p>Use the original Toolkit while the read-only connection is being set up.</p>
        <?php if ($error): ?><a class="btn sm" href="<?= e(ta_toolkit_href($section, $params + ($section === 'audience' ? ['days'=>$days] : []) + ['refresh'=>'1'])) ?>">Retry</a><?php endif; ?>
      </div>
    </section>
  <?php else: ?>
    <div class="toolkit-toolbar">
      <?php if ($isPeriod || $isSearchable): ?>
        <form method="get" class="toolkit-filter">
          <input type="hidden" name="section" value="<?= e($section) ?>">
          <?php if ($isPeriod): ?><label>Month<input name="month" type="month" class="field" value="<?= e($month) ?>"></label><?php endif; ?>
          <?php if ($isSearchable): ?><label>Search<input name="q" type="search" class="field" value="<?= e($search) ?>" maxlength="120"></label><?php endif; ?>
          <button type="submit" class="btn sm">Apply</button>
        </form>
      <?php endif; ?>
      <div class="toolkit-updated">
        <?= icon('clock') ?> Last updated
        <time datetime="<?= e($payload['updated_at']) ?>"><?= e(date('M j, g:i A T', strtotime($payload['updated_at']))) ?></time>
        <a class="btn sm" href="<?= e(ta_toolkit_href($section, $params + ($section === 'audience' ? ['days'=>$days] : []) + ['refresh'=>'1'])) ?>">Refresh</a>
      </div>
    </div>
    <?php ta_toolkit_render($payload, $days); ?>
    <?php if ($isSearchable && ($page || ($payload['data'][$section === 'activity' ? 'activity.list' : 'customers.report']['more'] ?? false))): ?>
      <nav class="content-pages" aria-label="TA Toolkit pages">
        <?php if ($page > 0): ?><a class="btn sm" href="<?= e(ta_toolkit_href($section, ['page'=>$page-1] + $params)) ?>">Previous</a><?php endif; ?>
        <span>Page <?= $page+1 ?></span>
        <?php if ($payload['data'][$section === 'activity' ? 'activity.list' : 'customers.report']['more'] ?? false): ?><a class="btn sm" href="<?= e(ta_toolkit_href($section, ['page'=>$page+1] + $params)) ?>">Next</a><?php endif; ?>
      </nav>
    <?php endif; ?>
  <?php endif; ?>
</div>
<?php page_footer(); ?>

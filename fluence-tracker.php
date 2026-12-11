<?php
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/ta-toolkit-layout.php';
require __DIR__ . '/inc/fluence-tracker-layout.php';
$user = require_login(['superadmin','admin']);
if (!personal_accounts_mode()) redirect(home_for($user));
if ($user['role'] !== 'superadmin' && !fluence_has_access($user)) {
    http_response_code(403);
    exit('Fluence Tracker is restricted to the configured viewer.');
}

header('Cache-Control: private, no-store');
$section = is_string($_GET['section'] ?? null) && isset(FLUENCE_SECTIONS[$_GET['section']]) ? $_GET['section'] : 'overview';
[$label, , $original] = FLUENCE_SECTIONS[$section];
$month = valid_month(is_string($_GET['month'] ?? null) ? $_GET['month'] : null) ?? date('Y-m');
$creator = max(0, filter_var($_GET['creator'] ?? null, FILTER_VALIDATE_INT) ?: 0);
$params = ['month'=>$month];
$creatorView = in_array($section, FLUENCE_CREATOR_SECTIONS, true);
if ($creatorView && $creator) $params['creator'] = $creator;
$sourceParams = [];
if ($original === 'dashboard.php') $sourceParams['m'] = $month;
if ($creatorView && $creator) {
    $sourceParams = ['id'=>$creator,'m'=>$month];
    if (in_array($section, ['monthly','goals','meetings','feedback'], true)) $sourceParams['view'] = 'monthly';
} elseif ($creatorView) {
    $original = 'dashboard.php';
}

$payload = null;
$error = null;
if ($section !== 'tools' && fluence_has_access($user)) {
    if (($_GET['refresh'] ?? '') === '1') unset($_SESSION['fluence_tracker_cache']);
    try {
        $payload = fluence_fetch($section, $params, $user);
    } catch (RuntimeException $failure) {
        $error = $failure->getMessage();
    }
}
page_header($label . ' · Fluence Tracker', 'fluence-' . $section);
?>
<div class="personal toolkit-page fluence-brand">
  <header class="personal-heading">
    <div><div class="module-wordmark fluence-wordmark"><img src="assets/module-brands/fluence.svg?v=<?= FL_VERSION ?>" width="144" height="22" alt="Fluence"><span>Tracker</span></div><h1><?= e($label) ?></h1><?php if (!empty($payload['creator'])): ?><p><?= e($payload['creator']['name']) ?></p><?php endif; ?></div>
    <div class="personal-heading-actions"><a class="btn primary" href="<?= e(FLUENCE_TRACKER_URL . $original . ($sourceParams ? '?' . http_build_query($sourceParams) : '')) ?>" target="_blank" rel="noopener noreferrer">Open Fluence <?= icon('external') ?></a></div>
  </header>

  <?php if ($section === 'tools'): ?>
    <div class="toolkit-tools">
      <?php foreach ([['Account','account.php','user'],['Users & Logins','users.php','key'],['Export CSV','export.php','download'],['Social sync setup','social-setup.php','settings']] as [$title,$path,$glyph]): ?>
        <a class="panel" href="<?= e(FLUENCE_TRACKER_URL . $path) ?>" target="_blank" rel="noopener noreferrer"><?= icon($glyph) ?><div><strong><?= e($title) ?></strong></div><?= icon('external') ?></a>
      <?php endforeach; ?>
    </div>
  <?php elseif (!$payload): ?>
    <section class="panel personal-analytics">
      <div class="personal-panel-heading"><h2>Fluence Tracker connection</h2></div>
      <div class="personal-empty"><?= icon('layers') ?><strong><?= e($error ?? 'This account is not linked to Fluence Tracker.') ?></strong>
        <p>Open the original Fluence workspace while the connection is being set up.</p>
        <?php if ($error): ?><a class="btn sm" href="<?= e(fluence_href($section, $params + ['refresh'=>'1'])) ?>">Retry</a><?php endif; ?>
      </div>
    </section>
  <?php else: ?>
    <div class="toolkit-toolbar">
      <?php if ($creatorView || in_array($section,['overview','directory'],true)): ?>
        <form method="get" class="toolkit-filter">
          <input type="hidden" name="section" value="<?= e($section) ?>">
          <?php if ($creatorView): ?><label>Creator<select name="creator" class="field">
            <option value="">Choose a creator</option>
            <?php foreach ($payload['creators'] as $option): ?><option value="<?= (int)$option['id'] ?>" <?= $creator === (int)$option['id'] ? 'selected' : '' ?>><?= e($option['name']) ?></option><?php endforeach; ?>
          </select></label><?php endif; ?>
          <label>Month<input name="month" type="month" class="field" value="<?= e($month) ?>"></label>
          <button class="btn sm" type="submit">Apply</button>
        </form>
      <?php endif; ?>
      <div class="toolkit-updated"><?= icon('clock') ?> Last updated
        <time datetime="<?= e($payload['updated_at']) ?>"><?= e(date('M j, g:i A T', strtotime($payload['updated_at']))) ?></time>
        <a href="<?= e(fluence_href($section, $params + ['refresh'=>'1'])) ?>" class="btn sm">Refresh</a>
      </div>
    </div>
    <?php if ($creatorView && $creator): ?>
      <nav class="trending-periods fluence-creator-links" aria-label="Selected creator views">
        <?php foreach (FLUENCE_CREATOR_SECTIONS as $tab): ?>
          <a href="<?= e(fluence_href($tab, $params)) ?>" <?= $tab === $section ? 'aria-current="page"' : '' ?>><?= e(FLUENCE_SECTIONS[$tab][0]) ?></a>
        <?php endforeach; ?>
      </nav>
    <?php endif; ?>
    <?php fluence_render($payload); ?>
  <?php endif; ?>
</div>
<?php page_footer(); ?>

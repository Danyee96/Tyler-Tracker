<?php
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/personal-trending.php';
$user = require_login(['superadmin','admin']);
if (!personal_accounts_mode()) redirect(home_for($user));

$period = personal_trending_period($_GET['period'] ?? null);
$owner = personal_accounts_owner();
page_header('Trending', 'personal-trending');
?>
<div class="personal">
  <header class="personal-heading">
    <div><h1>Trending</h1><p>Top-performing public posts and videos across all six profiles.</p></div>
  </header>
  <nav class="trending-periods" aria-label="Trending period">
    <?php foreach (PERSONAL_TRENDING_PERIODS as $key => $label): ?>
      <a href="personal-trending.php?period=<?= e($key) ?>" <?= $key === $period ? 'aria-current="page"' : '' ?>><?= e($label) ?></a>
    <?php endforeach; ?>
  </nav>
  <?php if (!social_enabled()): ?>
    <div class="personal-notice"><?= icon('pulse') ?><div><strong>Social sync needs setup</strong><span><?= $user['role'] === 'superadmin' ? '<a href="social-setup.php">Connect Apify in Settings</a> to collect content performance.' : 'Ask a Super Admin to connect Apify.' ?></span></div></div>
  <?php endif; ?>
  <div id="published-content" data-trending="1" data-enabled="<?= social_enabled() ? '1' : '0' ?>">
    <?php personal_trending_render($owner, $period, $_GET['post'] ?? null); ?>
  </div>
</div>
<?php page_footer(['social-content.js']); ?>

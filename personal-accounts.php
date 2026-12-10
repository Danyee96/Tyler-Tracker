<?php
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/personal-overview.php';
require __DIR__ . '/inc/social-content-layout.php';
$u = require_login(['superadmin', 'admin']);
if (!personal_accounts_mode()) redirect(home_for($u));

$owner = personal_accounts_owner();
$platform = is_string($_GET['platform'] ?? null) ? $_GET['platform'] : '';
if (!isset(PERSONAL_PROFILES[$platform])) $platform = '';
$view = $platform !== '' || ($_GET['view'] ?? '') === 'accounts' ? 'accounts' : 'overview';
if ($view === 'accounts' && $platform === '') $platform = array_key_first(PERSONAL_PROFILES);
$profile = is_string($_GET['profile'] ?? null) ? $_GET['profile'] : '';
if ($platform !== '' && !isset(PERSONAL_PROFILES[$platform][$profile])) $profile = array_key_first(PERSONAL_PROFILES[$platform]);

$accounts = personal_accounts_by_profile(social_accounts($owner));
$selected = $accounts[$platform][$profile] ?? null;

$isOverview = $view === 'overview';
page_header($isOverview ? 'Overview' : 'Accounts', $isOverview ? 'personal-overview' : 'personal-accounts');
?>
<div class="personal <?= $isOverview ? 'personal-overview-page' : 'personal-accounts-page' ?>">
  <header class="personal-heading">
    <div>
      <h1><?= $isOverview ? 'Social overview' : 'Accounts' ?></h1>
      <p><?= $isOverview ? 'Audience growth and recent content across Tyler Hill’s profiles.' : 'Browse content and audience analytics by profile.' ?></p>
    </div>
    <div class="personal-heading-actions">
      <?php if ($isOverview): ?><a class="btn primary" href="personal-accounts.php?view=accounts">View accounts <?= icon('arrow') ?></a><?php endif; ?>
      <?php if ($u['role'] === 'superadmin'): ?><a class="btn" href="social-setup.php"><?= icon('settings') ?> Settings</a><?php endif; ?>
    </div>
  </header>

  <?php if (!social_enabled()): ?>
    <div class="personal-notice"><?= icon('pulse') ?><div><strong>Social sync needs setup</strong><span>Connect Apify to collect audience stats and published content.</span></div></div>
  <?php endif; ?>

  <div id="social-channels" data-cid="<?= $owner ?>" data-manage="0" data-overview="<?= $view === 'overview' ? '1' : '0' ?>" data-personal-history="<?= $platform !== '' ? '1' : '0' ?>" data-sync="<?= social_enabled() ? '1' : '0' ?>">
    <?php if ($view === 'overview'): ?>
      <?php personal_overview($accounts); ?>
    <?php else: ?>
      <div class="personal-account-picker">
        <nav class="personal-platform-tabs" aria-label="Social platforms">
          <?php foreach (PERSONAL_PROFILES as $key => $profiles): ?>
            <a href="<?= e(personal_accounts_link($key)) ?>" <?= $platform === $key ? 'aria-current="page"' : '' ?>><?= personal_platform_mark($key) ?><span><?= e($key === 'x' ? 'X' : SOCIAL_PLATFORMS[$key]['label']) ?></span><small><?= count($profiles) ?></small></a>
          <?php endforeach; ?>
        </nav>
        <nav class="personal-profiles" aria-label="<?= e(SOCIAL_PLATFORMS[$platform]['label']) ?> profiles">
          <?php foreach (PERSONAL_PROFILES[$platform] as $handle => $name): ?>
            <a href="<?= e(personal_accounts_link($platform, $handle)) ?>" <?= $handle === $profile ? 'aria-current="page"' : '' ?>>
              <strong><?= e($name) ?></strong><span>@<?= e($handle) ?></span>
            </a>
          <?php endforeach; ?>
        </nav>
      </div>
      <section class="personal-detail" aria-label="<?= e(PERSONAL_PROFILES[$platform][$profile]) ?> analytics">
        <?php if ($selected) social_card($selected, false, true, true); ?>
      </section>
      <?php if ($selected): ?>
        <section id="published-content" class="panel personal-analytics personal-content" data-account-id="<?= (int)$selected['id'] ?>" data-enabled="<?= social_enabled() ? '1' : '0' ?>" aria-label="Published content">
          <?php social_content_panel($selected, social_content_filters($_GET)); ?>
        </section>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</div>
<?php page_footer($selected ? ['social.js', 'social-content.js'] : ['social.js']); ?>

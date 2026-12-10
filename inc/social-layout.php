<?php
defined('FL') or exit;

function social_card(array $account, bool $manage = false, bool $personal = false, bool $showHistory = false): void
{
    if ($personal) {
        personal_social_card($account, $showHistory);
        return;
    }
    $platform = SOCIAL_PLATFORMS[$account['platform']];
    $stats = $account['latest'];
    $status = !social_enabled() ? 'Setup required' : (!$account['is_active'] ? 'Paused' : match ($account['sync_status']) { 'syncing'=>'Updating…', 'ready'=>'Synced', 'error'=>'Needs attention', default=>'Awaiting first sync' });
    ?>
    <article class="social-card panel" data-social-id="<?= (int)$account['id'] ?>">
      <div class="social-card-head"><span class="social-platform platform-<?= e($account['platform']) ?>"><?= e($platform['label']) ?></span><span class="social-status"><?= e($status) ?></span></div>
      <a class="social-handle" href="<?= e($account['profile_url']) ?>" target="_blank" rel="noopener noreferrer">@<?= e($account['handle']) ?> <?= icon('external') ?></a>
      <?php if ($account['display_name']): ?><p class="hint"><?= e($account['display_name']) ?></p><?php endif; ?>
      <div class="social-main"><b><?= $stats ? number_format((int)$stats['followers']) : '—' ?></b><span><?= e($platform['metric']) ?></span></div>
      <?php if ($account['growth'] !== null): ?><p class="delta <?= $account['growth'] >= 0 ? 'up' : 'down' ?>"><?= $account['growth'] > 0 ? '+' : '' ?><?= number_format($account['growth']) ?> since <?= e(date('M j', strtotime($account['history'][0]['snapshot_date']))) ?></p><?php endif; ?>
      <?php if ($stats): ?><div class="social-secondary"><?php foreach (['posts'=>'Posts / videos','likes'=>'Total likes','views'=>'Channel views'] as $key=>$label): if ($stats[$key] === null) continue; ?><span><?= e($label) ?><b><?= number_format((int)$stats[$key]) ?></b></span><?php endforeach; ?></div><?php endif; ?>
      <?php if (count($account['history']) >= 2): ?><div class="social-spark" data-values="<?= e(json_encode(array_column($account['history'], 'followers'))) ?>"></div><?php endif; ?>
      <p class="hint">Last updated <?= $account['last_synced'] ? e(time_ago($account['last_synced'])) : 'never' ?><?= $account['last_synced'] && strtotime($account['last_synced']) < time()-social_interval()-3600 ? ' · Stats may be outdated' : '' ?></p>
      <?php if (!social_enabled()): ?><p class="social-error">Apify is not configured on this server. Ask your admin to add its token in config.local.php.</p><?php endif; ?>
      <?php if (!$manage && $account['is_active'] && social_enabled()): ?><button type="button" class="btn sm ghost" data-social-sync="<?= (int)$account['id'] ?>">Sync now</button><?php endif; ?>
      <?php if ($account['last_error']): ?><p class="social-error" role="status"><?= e($account['last_error']) ?></p><?php endif; ?>
      <?php if ($manage): ?><div class="social-controls">
      <?php foreach (['refresh'=>'Refresh stats', $account['is_active'] ? 'pause' : 'resume'=>$account['is_active'] ? 'Pause' : 'Resume', 'remove'=>'Remove'] as $action=>$label): ?>
      <form method="post" <?= $action === 'remove' ? 'onsubmit="return confirm(\'Remove this channel and its saved stats?\')"' : '' ?>><?= csrf_field() ?><input type="hidden" name="account_id" value="<?= (int)$account['id'] ?>"><input type="hidden" name="act" value="<?= $action ?>"><button class="btn sm <?= $action === 'remove' ? 'danger' : '' ?>" type="submit" <?= $action === 'refresh' && (!$account['is_active'] || !social_enabled()) ? 'disabled' : '' ?>><?= e($label) ?></button></form>
      <?php endforeach; ?></div><?php endif; ?>
      <?php if ($manage && $account['history']): ?><details class="social-history"><summary>Stats history</summary><div class="mtable-wrap"><table class="mtable"><thead><tr><th>Date</th><th><?= e($platform['metric']) ?></th></tr></thead><tbody><?php foreach (array_reverse($account['history']) as $day): ?><tr><td><?= e($day['snapshot_date']) ?></td><td><?= number_format((int)$day['followers']) ?></td></tr><?php endforeach; ?></tbody></table></div></details><?php endif; ?>
    </article>
    <?php
}

function personal_social_card(array $account, bool $showHistory): void
{
    $platform = $account['platform'];
    $stats = $account['latest'];
    $history = $account['history'];
    $name = PERSONAL_PROFILES[$platform][$account['handle']] ?? $account['handle'];
    $growth = $account['growth'];
    $stale = $account['last_synced'] && strtotime($account['last_synced']) < time() - social_interval() - 3600;
    $status = !social_enabled() ? 'Setup required' : (!$account['is_active'] ? 'Paused' : match ($account['sync_status']) {
        'syncing'=>'Updating…', 'ready'=>'Synced', 'error'=>'Needs attention', default=>'Awaiting first sync',
    });
    $metrics = ['posts'=>'Posts / videos', 'likes'=>'Total likes', 'views'=>'Channel views'];
    $show = static fn($value): string => $value === null ? '—' : number_format((int)$value);
    ?>
    <article class="social-card panel personal-profile-summary" data-social-id="<?= (int)$account['id'] ?>">
      <header class="personal-profile-head">
        <?= personal_platform_mark($platform) ?>
        <div class="personal-profile-identity">
          <h2 class="personal-card-name"><?= e($name) ?></h2>
          <a class="social-handle" href="<?= e($account['profile_url']) ?>" target="_blank" rel="noopener noreferrer">@<?= e($account['handle']) ?> <?= icon('external') ?></a>
        </div>
        <div class="personal-profile-actions">
          <span class="social-status"><?= e($status) ?></span>
          <?php if ($account['is_active'] && social_enabled()): ?><button type="button" class="btn sm" data-social-sync="<?= (int)$account['id'] ?>">Sync now</button><?php endif; ?>
        </div>
      </header>
      <div class="personal-account-metrics">
        <div><span><?= e(SOCIAL_PLATFORMS[$platform]['metric']) ?></span><strong><?= $show($stats['followers'] ?? null) ?></strong></div>
        <div><span>Audience change · 30 days</span><strong class="<?= $growth === null ? '' : ($growth > 0 ? 'up' : ($growth < 0 ? 'down' : '')) ?>"><?= $growth > 0 ? '+' : '' ?><?= $show($growth) ?></strong></div>
        <?php foreach ($metrics as $key => $label): ?>
          <?php if (isset($stats[$key])): ?><div><span><?= e($label) ?></span><strong><?= $show($stats[$key]) ?></strong></div><?php endif; ?>
        <?php endforeach; ?>
        <?php if (count($history) >= 2):
            $labels = array_map(fn($day) => date('M j, Y', strtotime($day['snapshot_date'])) . ': ' . $show($day['followers']), $history);
        ?>
          <div class="personal-account-trend"><span>Audience trend</span><div class="social-spark" data-point-labels="<?= e(json_encode($labels)) ?>" data-chart-width="160" data-values="<?= e(json_encode(array_column($history, 'followers'))) ?>"></div></div>
        <?php endif; ?>
      </div>
      <div class="personal-profile-foot">
        <small><?= icon('clock') ?> <?= $account['last_synced'] ? 'Audience updated ' . e(time_ago($account['last_synced'])) : 'No audience sync yet' ?><?= $stale ? ' · Stats may be outdated' : '' ?></small>
        <a href="#published-content">Posts &amp; videos <?= icon('arrow') ?></a>
      </div>
      <?php if ($account['last_error']): ?><p class="social-error" role="status"><?= e($account['last_error']) ?></p><?php endif; ?>
      <?php if ($showHistory && $history): ?>
      <details class="social-history"><summary>Audience history · Last 30 days</summary>
        <div class="mtable-wrap"><table class="mtable">
          <thead><tr><th scope="col">Date</th><th scope="col"><?= e(SOCIAL_PLATFORMS[$platform]['metric']) ?></th></tr></thead>
          <tbody><?php foreach (array_reverse($history) as $day): ?><tr><td><?= e($day['snapshot_date']) ?></td><td><?= $show($day['followers']) ?></td></tr><?php endforeach; ?></tbody>
        </table></div>
      </details>
      <?php endif; ?>
    </article>
    <?php
}

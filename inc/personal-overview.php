<?php
defined('FL') or exit;

function personal_overview(array $accounts): void
{
    $platforms = [];
    $total = ['subscribers' => 0, 'followers' => 0];
    $coverage = ['subscribers' => 0, 'followers' => 0];
    $ready = 0;
    $largest = 0;
    $accountIds = [];
    foreach (PERSONAL_PROFILES as $platform => $profiles) {
        $group = ['total' => 0, 'reported' => 0, 'change' => 0, 'comparable' => 0];
        $metric = $platform === 'youtube' ? 'subscribers' : 'followers';
        foreach (array_keys($profiles) as $handle) {
            $account = $accounts[$platform][$handle] ?? null;
            $stats = $account['latest'] ?? null;
            if ($account) $accountIds[] = (int)$account['id'];
            if ($stats !== null) {
                $audience = (int)$stats['followers'];
                $group['total'] += $audience;
                $total[$metric] += $audience;
                $group['reported']++;
                $coverage[$metric]++;
                $ready++;
                $largest = max($largest, $audience);
            }
            if (($account['growth'] ?? null) !== null) {
                $group['change'] += $account['growth'];
                $group['comparable']++;
            }
        }
        $platforms[$platform] = $group;
    }
    $contentCount = 0;
    $recentContent = [];
    if ($accountIds) {
        $placeholders = implode(',', array_fill(0, count($accountIds), '?'));
        $contentCount = (int)q("SELECT COUNT(*) FROM social_content WHERE account_id IN ($placeholders)", $accountIds)->fetchColumn();
        $recentContent = q("SELECT p.*, a.platform, a.handle FROM social_content p JOIN social_accounts a ON a.id=p.account_id
            WHERE p.account_id IN ($placeholders) AND p.published_at IS NOT NULL
            ORDER BY p.published_at DESC, p.account_id DESC, p.external_id DESC LIMIT 4", $accountIds)->fetchAll();
    }
    $profileCount = array_sum(array_map('count', PERSONAL_PROFILES));
    $youtubeCount = count(PERSONAL_PROFILES['youtube']);
    $show = static fn($value): string => $value === null ? '—' : number_format((int)$value);
    $change = static fn($value): string => $value === null ? '—' : ($value > 0 ? '+' : '') . number_format($value);
    $formatDate = static fn(string $date): string => date('M j, Y', strtotime($date));
    ?>
    <div class="personal-kpis">
      <section class="panel personal-kpi">
        <div class="personal-kpi-label"><?= personal_platform_mark('youtube') ?><h2>YouTube subscribers</h2></div>
        <strong><?= $show($coverage['subscribers'] ? $total['subscribers'] : null) ?></strong>
        <small><?= $coverage['subscribers'] ?> of <?= $youtubeCount ?> channels reporting</small>
      </section>
      <section class="panel personal-kpi">
        <div class="personal-kpi-label"><span class="personal-kpi-icon"><?= icon('users') ?></span><h2>Social followers</h2></div>
        <strong><?= $show($coverage['followers'] ? $total['followers'] : null) ?></strong>
        <small><?= $coverage['followers'] ?> of <?= $profileCount - $youtubeCount ?> profiles reporting</small>
      </section>
      <section class="panel personal-kpi">
        <div class="personal-kpi-label"><span class="personal-kpi-icon"><?= icon('layers') ?></span><h2>Tracked content</h2></div>
        <strong><?= number_format($contentCount) ?></strong><small>Posts and videos collected</small>
      </section>
      <section class="panel personal-kpi">
        <div class="personal-kpi-label"><span class="personal-kpi-icon"><?= icon('pulse') ?></span><h2>Audience coverage</h2></div>
        <strong><?= $ready ?><span> / <?= $profileCount ?></span></strong>
        <progress aria-label="Profiles with recorded stats" value="<?= $ready ?>" max="<?= $profileCount ?>"><?= $ready ?> of <?= $profileCount ?></progress>
      </section>
    </div>
    <div class="personal-insights">
    <section class="panel personal-analytics">
      <div class="personal-panel-heading">
        <div><h2>Platform performance</h2><p>Audience and growth by platform.</p></div>
        <span class="personal-period"><?= icon('calendar') ?> Last 30 days</span>
      </div>
      <div class="mtable-wrap">
        <table class="mtable">
          <thead><tr><th scope="col">Platform</th><th scope="col">Audience</th><th scope="col">Change</th><th scope="col">Reporting</th></tr></thead>
          <tbody>
          <?php foreach ($platforms as $platform => $group): ?>
            <tr>
              <th scope="row"><span class="platform-table-name"><?= personal_platform_mark($platform) ?><?= e($platform === 'x' ? 'X' : SOCIAL_PLATFORMS[$platform]['label']) ?></span></th>
              <td><?= $show($group['reported'] ? $group['total'] : null) ?> <small><?= e(strtolower(SOCIAL_PLATFORMS[$platform]['metric'])) ?></small></td>
              <td><span class="personal-growth <?= $group['change'] < 0 ? 'down' : ($group['change'] > 0 ? 'up' : '') ?>"><?= $change($group['comparable'] ? $group['change'] : null) ?></span><?php if ($group['comparable']): ?> <small>across <?= $group['comparable'] ?> <?= $group['comparable'] === 1 ? 'profile' : 'profiles' ?></small><?php endif; ?></td>
              <td><?= $group['reported'] ?> of <?= count(PERSONAL_PROFILES[$platform]) ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>
    <section class="panel personal-analytics personal-recent">
      <div class="personal-panel-heading"><div><h2>Recent content</h2><p>Latest published across Tyler’s profiles.</p></div></div>
      <?php if (!$recentContent): ?>
        <div class="personal-empty"><?= icon('layers') ?><strong>No content collected yet</strong><p>Posts and videos will appear after the first content sync.</p></div>
      <?php else: ?>
        <ul class="personal-recent-list">
        <?php foreach ($recentContent as $post):
            $published = new DateTimeImmutable($post['published_at'], new DateTimeZone('UTC'));
            if ($post['date_precision'] === 'time') $published = $published->setTimezone(new DateTimeZone(date_default_timezone_get()));
        ?>
          <li>
            <?= personal_platform_mark($post['platform']) ?>
            <div class="personal-recent-copy">
              <a href="<?= e($post['url']) ?>" target="_blank" rel="noopener noreferrer"><?= e($post['caption'] ?: $post['kind']) ?> <?= icon('external') ?></a>
              <small><a href="<?= e(personal_accounts_link($post['platform'], $post['handle'])) ?>#published-content">@<?= e($post['handle']) ?></a> · <time datetime="<?= e($published->format('Y-m-d')) ?>"><?= $post['date_precision'] === 'approximate' ? 'Approx. ' : '' ?><?= e($published->format('M j')) ?></time></small>
            </div>
            <?php if ($post['views'] !== null): ?><div class="personal-recent-views"><strong><?= $show($post['views']) ?></strong><small>views</small></div><?php endif; ?>
          </li>
        <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </section>
    </div>
    <section class="panel personal-analytics">
      <div class="personal-panel-heading"><div><h2>Profile analytics</h2><p>Compare audience, engagement, and recent trends across all six profiles.</p></div></div>
      <div class="mtable-wrap">
        <table class="mtable personal-profile-table" role="table">
          <thead role="rowgroup"><tr role="row"><th scope="col" role="columnheader">Profile</th><th scope="col" role="columnheader">Audience</th><th scope="col" role="columnheader">Change</th><th scope="col" role="columnheader">Trend · 30 days</th><th scope="col" role="columnheader">Posts / videos</th><th scope="col" role="columnheader">Likes</th><th scope="col" role="columnheader">Views</th><th scope="col" role="columnheader">Last synced</th></tr></thead>
          <tbody role="rowgroup">
          <?php foreach (PERSONAL_PROFILES as $platform => $profiles): ?>
            <?php foreach ($profiles as $handle => $name):
                $account = $accounts[$platform][$handle] ?? [];
                $stats = $account['latest'] ?? [];
                $history = $account['history'] ?? [];
                $audience = $stats['followers'] ?? null;
                $growth = $account['growth'] ?? null;
                $snapshotDate = isset($stats['snapshot_date']) ? $formatDate($stats['snapshot_date']) : '';
                $growthDates = count($history) >= 2 ? $formatDate($history[0]['snapshot_date']) . ' – ' . $formatDate($history[array_key_last($history)]['snapshot_date']) : '';
                $trendLabels = array_map(fn($day) => $formatDate($day['snapshot_date']) . ': ' . $show($day['followers']), $history);
            ?>
              <tr role="row">
                <th scope="row" role="rowheader"><a href="<?= e(personal_accounts_link($platform, $handle)) ?>"><?= e($name) ?></a><small><?= e(SOCIAL_PLATFORMS[$platform]['label']) ?> · @<?= e($handle) ?></small></th>
                <td role="cell" data-label="Audience" title="<?= e($snapshotDate) ?>"><?= $show($audience) ?><?php if ($largest > 0 && $audience !== null): ?><meter aria-label="Audience relative to largest profile" min="0" max="<?= $largest ?>" value="<?= (int)$audience ?>"></meter><?php endif; ?></td>
                <td role="cell" data-label="Change" title="<?= e($growthDates) ?>" class="<?= $growth === null ? '' : ($growth < 0 ? 'down' : ($growth > 0 ? 'up' : '')) ?>"><?= $change($growth) ?></td>
                <td role="cell" data-label="Trend"><?php if (count($history) >= 2): ?><span class="social-spark personal-trend" data-point-labels="<?= e(json_encode($trendLabels)) ?>" data-values="<?= e(json_encode(array_column($history, 'followers'))) ?>"></span><?php else: ?>—<?php endif; ?></td>
                <td role="cell" data-label="Posts" title="<?= e($snapshotDate) ?>"><?= $show($stats['posts'] ?? null) ?></td>
                <td role="cell" data-label="Likes" title="<?= e($snapshotDate) ?>"><?= $show($stats['likes'] ?? null) ?></td>
                <td role="cell" data-label="Views" title="<?= e($snapshotDate) ?>"><?= $show($stats['views'] ?? null) ?></td>
                <td role="cell" data-label="Last synced"><?php if (!empty($account['last_synced'])): ?><?= e(date('M j, Y', strtotime($account['last_synced']))) ?><?php else: ?>—<?php endif; ?></td>
              </tr>
            <?php endforeach; ?>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>
    <section class="panel personal-analytics">
      <div class="personal-panel-heading"><div><h2>Audience history</h2><p>Daily counts and changes between recorded snapshots.</p></div><span class="personal-period"><?= icon('calendar') ?> Last 30 days</span></div>
      <?php if (!array_filter($accounts, fn($profiles) => array_filter($profiles, fn($account) => $account['history']))): ?><div class="personal-empty"><?= icon('trend') ?><strong>No audience history yet</strong><p>History starts with the first successful sync.</p></div><?php endif; ?>
      <?php foreach (PERSONAL_PROFILES as $platform => $profiles): ?>
        <?php foreach ($profiles as $handle => $name):
            $history = $accounts[$platform][$handle]['history'] ?? [];
            if (!$history) continue;
        ?>
          <details class="personal-progress" data-progress-profile="<?= e($platform . ':' . $handle) ?>">
            <summary><strong><?= e($name) ?></strong><span><?= e(SOCIAL_PLATFORMS[$platform]['label']) ?> · @<?= e($handle) ?></span></summary>
            <div class="mtable-wrap">
              <table class="mtable" aria-label="<?= e($name . ' audience progress') ?>">
                <thead><tr><th scope="col">Snapshot date</th><th scope="col"><?= e(SOCIAL_PLATFORMS[$platform]['metric']) ?></th><th scope="col">Change</th></tr></thead>
                <tbody>
                <?php for ($index = count($history) - 1; $index >= 0; $index--):
                    $day = $history[$index];
                    $previous = $history[$index - 1] ?? null;
                    $date = $formatDate($day['snapshot_date']);
                    $difference = $previous ? (int)$day['followers'] - (int)$previous['followers'] : null;
                    $comparison = $previous ? $formatDate($previous['snapshot_date']) . ' – ' . $date : '';
                ?>
                  <tr>
                    <th scope="row"><time datetime="<?= e($day['snapshot_date']) ?>"><?= e($date) ?></time></th>
                    <td title="<?= e($date) ?>"><?= $show($day['followers']) ?></td>
                    <td title="<?= e($comparison) ?>"><?= $change($difference) ?></td>
                  </tr>
                <?php endfor; ?>
                </tbody>
              </table>
            </div>
          </details>
        <?php endforeach; ?>
      <?php endforeach; ?>
    </section>
    <?php
}

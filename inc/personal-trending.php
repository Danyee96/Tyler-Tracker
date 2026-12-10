<?php
defined('FL') or exit;

const PERSONAL_TRENDING_PERIODS = ['day'=>'Today', 'week'=>'This week', 'overall'=>'All time'];

function personal_trending_period(mixed $value): string
{
    return is_string($value) && isset(PERSONAL_TRENDING_PERIODS[$value]) ? $value : 'week';
}

function personal_trending_rankings(int $owner, string $period, ?DateTimeImmutable $today = null): array
{
    $today ??= new DateTimeImmutable('today');
    $accounts = q("SELECT id, platform, handle FROM social_accounts WHERE creator_id=? AND sync_status<>'archived'", [$owner])->fetchAll();
    $accounts = array_filter($accounts, fn($account) => isset(PERSONAL_PROFILES[$account['platform']][$account['handle']]));
    $ids = array_column($accounts, 'id');
    if (!$ids) return ['items'=>[], 'recent'=>false];

    $parameters = implode(',', array_fill(0, count($ids), '?'));
    $columns = 'p.*, a.platform, a.handle';
    $from = 'social_content p JOIN social_accounts a ON a.id=p.account_id';
    $scope = "p.account_id IN ($parameters)";
    $order = 'p.views DESC, p.published_at DESC, p.account_id, p.external_id';
    if ($period === 'overall') {
        $items = q("SELECT $columns FROM $from WHERE $scope AND p.views IS NOT NULL ORDER BY $order LIMIT 25", $ids)->fetchAll();
        return ['items'=>$items, 'recent'=>false];
    }

    $day = $period === 'day';
    $start = $today->modify($day ? '-1 day' : '-7 days');
    $minimumEnd = $day ? $today : $today->modify('-1 day');
    $items = q("SELECT $columns, latest.views AS ranked_views, latest.views - first.views AS view_growth,
                   history.first_date, history.last_date
        FROM $from
        JOIN (
            SELECT account_id, external_id, MIN(snapshot_date) AS first_date, MAX(snapshot_date) AS last_date
            FROM social_content_views
            WHERE snapshot_date BETWEEN ? AND ? AND account_id IN ($parameters)
            GROUP BY account_id, external_id
        ) history ON history.account_id=p.account_id AND history.external_id=p.external_id
        JOIN social_content_views first ON first.account_id=history.account_id
             AND first.external_id=history.external_id AND first.snapshot_date=history.first_date
        JOIN social_content_views latest ON latest.account_id=history.account_id
             AND latest.external_id=history.external_id AND latest.snapshot_date=history.last_date
        WHERE history.first_date < history.last_date AND history.last_date >= ? AND latest.views > first.views
        ORDER BY view_growth DESC, ranked_views DESC, p.published_at DESC, p.account_id, p.external_id
        LIMIT 25", [$start->format('Y-m-d'), $today->format('Y-m-d'), ...$ids, $minimumEnd->format('Y-m-d')])->fetchAll();
    if ($items) return ['items'=>$items, 'recent'=>false];

    $utc = new DateTimeZone('UTC');
    $publishedFrom = ($day ? $today : $start)->setTimezone($utc)->format('Y-m-d H:i:s');
    $publishedUntil = $today->modify('+1 day')->setTimezone($utc)->format('Y-m-d H:i:s');
    $items = q("SELECT $columns FROM $from WHERE $scope AND p.views IS NOT NULL
        AND p.published_at>=? AND p.published_at<? ORDER BY $order LIMIT 25", [...$ids, $publishedFrom, $publishedUntil])->fetchAll();
    return ['items'=>$items, 'recent'=>(bool)$items];
}

function personal_trending_thumbnail(array $post, bool $featured = false): void
{
    $platform = $post['platform'];
    $url = social_content_thumbnail_url($platform, $post['thumbnail_url'] ?? null);
    if ($platform === 'youtube' && preg_match('/^[A-Za-z0-9_-]{11}$/D', $post['external_id'])) {
        $url = 'https://i.ytimg.com/vi/' . $post['external_id'] . '/hqdefault.jpg';
    }
    ?>
    <span class="trending-thumbnail" aria-hidden="true">
      <?= personal_platform_mark($platform) ?>
      <?php if ($url): ?><img src="<?= e($url) ?>" alt="" width="<?= $featured ? 320 : 88 ?>" height="<?= $featured ? 180 : 50 ?>" loading="lazy" decoding="async" referrerpolicy="no-referrer"><?php endif; ?>
    </span>
    <?php
}

function personal_trending_highlights(array $items, string $period, bool $growth, string $selected): void
{
    $groups = [];
    $featured = $items[0];
    $rank = 1;
    foreach ($items as $index => $post) {
        $id = (int)$post['account_id'];
        if ($selected === $id . ':' . $post['external_id']) {
            $featured = $post;
            $rank = $index + 1;
        }
        $groups[$id] ??= ['platform'=>$post['platform'], 'handle'=>$post['handle'], 'score'=>0, 'posts'=>0];
        $groups[$id]['score'] += (int)($growth ? $post['view_growth'] : $post['views']);
        $groups[$id]['posts']++;
    }
    uasort($groups, static fn($a, $b) => $b['score'] <=> $a['score']);
    $maxScore = max(1, max(array_column($groups, 'score')));
    $platform = $featured['platform'];
    $handle = $featured['handle'];
    $name = PERSONAL_PROFILES[$platform][$handle];
    $dates = q('SELECT snapshot_date, views FROM social_content_views WHERE account_id=? AND external_id=? ORDER BY snapshot_date DESC LIMIT 14',
        [$featured['account_id'], $featured['external_id']])->fetchAll();
    $dates = array_reverse($dates);
    $date = $featured['published_at'] ? new DateTimeImmutable($featured['published_at'], new DateTimeZone('UTC')) : null;
    if ($date && $featured['date_precision'] === 'time') $date = $date->setTimezone(new DateTimeZone(date_default_timezone_get()));
    $metrics = ['views'=>'Total views', 'likes'=>'Likes', 'comments'=>$platform === 'x' ? 'Replies' : 'Comments',
        'shares'=>$platform === 'x' ? 'Reposts' : 'Shares', 'saves'=>'Saves'];
    if ($growth) $metrics = ['view_growth'=>'Views gained'] + $metrics;
    $formatDate = static fn(string $value): string => date('M j, Y', strtotime($value));
    ?>
    <div class="trending-highlights">
      <section id="trending-details" class="panel trending-feature" aria-labelledby="trending-feature-heading">
        <div class="trending-feature-head">
          <div><h2 id="trending-feature-heading"><?= $rank === 1 ? 'Top post' : 'Post analytics' ?></h2><p>#<?= $rank ?> by <?= $growth ? 'views gained' : 'total views' ?> · <?= e(PERSONAL_TRENDING_PERIODS[$period]) ?></p></div>
          <?= personal_platform_mark($platform) ?>
        </div>
        <div class="trending-feature-body">
          <a class="trending-feature-image" href="<?= e($featured['url']) ?>" target="_blank" rel="noopener noreferrer" aria-label="Open original post"><?php personal_trending_thumbnail($featured, true); ?></a>
          <div class="trending-feature-info">
            <h3><?= e($featured['caption'] ?: $featured['kind']) ?></h3>
            <div class="trending-feature-meta">
              <a href="<?= e(personal_accounts_link($platform, $handle)) ?>#published-content"><?= e($name) ?> · @<?= e($handle) ?></a>
              <span><?= e($featured['kind']) ?><?php if ($date): ?> · <time datetime="<?= e($date->format('Y-m-d')) ?>"><?= $featured['date_precision'] === 'approximate' ? 'Approx. ' : '' ?><?= e($date->format('M j, Y')) ?></time><?php endif; ?></span>
            </div>
            <dl class="trending-feature-metrics">
              <?php foreach ($metrics as $key => $label): if ($featured[$key] === null) continue; ?>
                <div><dt><?= e($label) ?></dt><dd <?= $key === 'view_growth' ? 'class="up"' : '' ?>><?= $key === 'view_growth' ? '+' : '' ?><?= number_format((int)$featured[$key]) ?></dd></div>
              <?php endforeach; ?>
            </dl>
            <?php if ($growth): ?><p class="trending-feature-range"><?= icon('calendar') ?> Growth measured <?= e($formatDate($featured['first_date']) . ' – ' . $formatDate($featured['last_date'])) ?></p><?php endif; ?>
            <a href="<?= e($featured['url']) ?>" class="btn sm trending-open" target="_blank" rel="noopener noreferrer">Open original <?= icon('external') ?></a>
          </div>
        </div>
        <?php if (count($dates) >= 2): ?>
          <div class="trending-feature-chart">
            <strong>View history</strong>
            <div class="trending-history-chart" data-values="<?= e(json_encode(array_column($dates, 'views'))) ?>" data-labels="<?= e(json_encode(array_map(fn($day) => $formatDate($day['snapshot_date']) . ' · ' . number_format((int)$day['views']) . ' views', $dates))) ?>"></div>
            <div class="trending-chart-axis"><time datetime="<?= e($dates[0]['snapshot_date']) ?>"><?= e($formatDate($dates[0]['snapshot_date'])) ?></time><time datetime="<?= e($dates[array_key_last($dates)]['snapshot_date']) ?>"><?= e($formatDate($dates[array_key_last($dates)]['snapshot_date'])) ?></time></div>
          </div>
        <?php endif; ?>
      </section>

      <section class="panel trending-accounts" aria-labelledby="trending-accounts-heading">
        <div class="trending-feature-head"><div><h2 id="trending-accounts-heading">Trending accounts</h2><p>By combined <?= $growth ? 'views gained' : 'total views' ?> across posts in this leaderboard.</p></div></div>
        <ol>
          <?php foreach ($groups as $group):
              $name = PERSONAL_PROFILES[$group['platform']][$group['handle']];
          ?>
            <li>
              <div class="trending-account-line">
                <?= personal_platform_mark($group['platform']) ?>
                <div class="trending-account-name"><a href="<?= e(personal_accounts_link($group['platform'], $group['handle'])) ?>#published-content"><?= e($name) ?></a><span>@<?= e($group['handle']) ?> · <?= $group['posts'] ?> ranked <?= $group['posts'] === 1 ? 'post' : 'posts' ?></span></div>
                <strong><?= $growth ? '+' : '' ?><?= number_format($group['score']) ?></strong>
                <span class="trending-account-bar" aria-hidden="true"><i style="width: <?= (int)round(100 * $group['score'] / $maxScore) ?>%"></i></span>
              </div>
            </li>
          <?php endforeach; ?>
        </ol>
      </section>
    </div>
    <?php
}

function personal_trending_render(int $owner, string $period, mixed $selected = null): void
{
    ['items'=>$items, 'recent'=>$recent] = personal_trending_rankings($owner, $period);
    $growth = $period !== 'overall' && !$recent;
    $title = $growth ? 'Biggest gains in views' : ($recent ? 'Top recent uploads' : 'Most viewed content');
    $description = $growth
        ? ($period === 'day' ? 'Views gained between yesterday’s and today’s recorded counts.' : 'Views gained between available snapshots over the last seven days.')
        : ($recent ? 'Ranked by total views for posts published in this period while view history builds up.' : 'Ranked by the latest reported lifetime views for each tracked post.');
    $format = static fn($number): string => $number === null ? '—' : number_format((int)$number);
    $formatDate = static fn(string $date): string => date('M j, Y', strtotime($date));
    $workspace = new DateTimeZone(date_default_timezone_get());
    $utc = new DateTimeZone('UTC');
    ?>
    <?php if ($items) personal_trending_highlights($items, $period, $growth, is_string($selected) ? $selected : ''); ?>
    <section class="panel personal-analytics trending-panel">
      <div class="personal-panel-heading">
        <div><h2><?= $items ? 'Content leaderboard' : e($title) ?></h2><p><?= e($description) ?></p></div>
        <span class="personal-period"><?= icon('calendar') ?> <?= e(PERSONAL_TRENDING_PERIODS[$period]) ?></span>
      </div>
      <?php if (!$items): ?>
        <div class="personal-empty"><?= icon('trend') ?><strong><?= $growth ? 'No view gains recorded for this period' : 'No view counts collected yet' ?></strong><p><?= $growth ? 'As post views are collected on different days, gains will appear here.' : 'Rankings will appear after content sync collects public view counts.' ?></p></div>
      <?php else: ?>
        <div class="mtable-wrap">
          <table class="mtable trending-table" role="table">
            <thead role="rowgroup"><tr role="row">
              <th scope="col" role="columnheader">Rank</th><th scope="col" role="columnheader">Content</th><th scope="col" role="columnheader">Published</th>
              <?php if ($growth): ?><th scope="col" role="columnheader">Views gained</th><?php endif; ?>
              <th scope="col" role="columnheader">Total views</th><th scope="col" role="columnheader">Likes</th>
            </tr></thead>
            <tbody role="rowgroup">
            <?php foreach ($items as $index => $post):
                $published = $post['published_at'] ? new DateTimeImmutable($post['published_at'], $utc) : null;
                if ($published && $post['date_precision'] === 'time') $published = $published->setTimezone($workspace);
                $profile = PERSONAL_PROFILES[$post['platform']][$post['handle']];
            ?>
              <tr role="row">
                <td class="trending-rank" role="cell" aria-label="<?= 'Rank ' . ($index + 1) ?>"><?= $index + 1 ?></td>
                <th scope="row" role="rowheader">
                  <div class="trending-content"><?php personal_trending_thumbnail($post); ?><div>
                    <a class="trending-content-title" href="<?= e($post['url']) ?>" target="_blank" rel="noopener noreferrer"><?= e($post['caption'] ?: $post['kind']) ?> <?= icon('external') ?></a>
                    <small><a href="<?= e(personal_accounts_link($post['platform'], $post['handle'])) ?>#published-content"><?= e($profile) ?></a> · <?= e(SOCIAL_PLATFORMS[$post['platform']]['label']) ?> · <?= e($post['kind']) ?></small>
                    <small><a class="trending-analytics-link" href="<?= e('personal-trending.php?' . http_build_query(['period'=>$period, 'post'=>$post['account_id'] . ':' . $post['external_id']])) ?>#trending-details">View analytics <?= icon('arrow') ?></a></small>
                  </div></div>
                </th>
                <td class="trending-date" role="cell" data-label="Published"><?php if ($published): ?><time datetime="<?= e($published->format('Y-m-d')) ?>"><?= $post['date_precision'] === 'approximate' ? 'Approx. ' : '' ?><?= e($published->format('M j, Y')) ?></time><?php else: ?>—<?php endif; ?></td>
                <?php if ($growth): ?>
                    <td role="cell" data-label="Views gained" class="up trending-growth" title="<?= e($formatDate($post['first_date']) . ' – ' . $formatDate($post['last_date'])) ?>">+<?= $format($post['view_growth']) ?><small><?= e(date('M j', strtotime($post['first_date'])) . ' – ' . date('M j', strtotime($post['last_date']))) ?></small></td>
                <?php endif; ?>
                <td role="cell" data-label="Total views"><strong><?= $format($post['views']) ?></strong></td>
                <td role="cell" data-label="Likes"><?= $format($post['likes']) ?></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <p class="trending-note">Up to 25 posts and videos. Platforms report views differently.</p>
      <?php endif; ?>
    </section>
    <?php
}

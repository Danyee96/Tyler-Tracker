<?php
defined('FL') or exit;

function ta_toolkit_number(mixed $value): string
{
    return is_numeric($value) ? number_format((float)$value) : '—';
}

function ta_toolkit_kpis(array $metrics): void
{
    ?><div class="personal-kpis toolkit-kpis">
    <?php foreach ($metrics as $label => $value): ?>
        <section class="panel personal-kpi"><div class="personal-kpi-label"><h2><?= e($label) ?></h2></div><strong><?= e((string)$value) ?></strong></section>
    <?php endforeach; ?>
    </div><?php
}

function ta_toolkit_table(string $title, array $columns, array $rows, string $empty = 'No records in this view.'): void
{
    ?>
    <section class="panel personal-analytics toolkit-table">
      <div class="personal-panel-heading"><h2><?= e($title) ?></h2></div>
      <?php if (!$rows): ?>
        <p class="toolkit-table-empty"><?= e($empty) ?></p>
      <?php else: ?>
        <div class="mtable-wrap"><table class="mtable">
          <thead><tr><?php foreach ($columns as $column): ?><th scope="col"><?= e($column) ?></th><?php endforeach; ?></tr></thead>
          <tbody>
          <?php foreach ($rows as $row): ?>
            <tr><?php foreach (array_values($row) as $index => $value): ?>
              <?php if ($index === 0): ?><th scope="row"><?= e($value === null ? '—' : (string)$value) ?></th>
              <?php else: ?><td><?= e($value === null ? '—' : (string)$value) ?></td><?php endif; ?>
            <?php endforeach; ?></tr>
          <?php endforeach; ?>
          </tbody>
        </table></div>
      <?php endif; ?>
    </section>
    <?php
}

function ta_toolkit_link_table(string $title, array $rows): void
{
    ?>
    <section class="panel personal-analytics toolkit-table">
      <div class="personal-panel-heading"><h2><?= e($title) ?></h2></div>
      <?php if (!$rows): ?><p class="toolkit-table-empty">No published posts in this view.</p>
      <?php else: ?>
        <div class="mtable-wrap"><table class="mtable">
          <thead><tr><th scope="col">Post</th><th scope="col">Profile</th><th scope="col">Published</th><th scope="col">Views</th><th scope="col">Likes</th></tr></thead>
          <tbody>
          <?php foreach ($rows as $post):
            $url = $post['url'] ?? '';
            $safe = is_string($url) && preg_match('~^https://~i', $url) && filter_var($url, FILTER_VALIDATE_URL);
          ?>
            <tr>
              <th scope="row"><?php if ($safe): ?><a href="<?= e($url) ?>" target="_blank" rel="noopener noreferrer"><?= e($post['caption'] ?: 'Published post') ?> <?= icon('external') ?></a><?php else: ?><?= e($post['caption'] ?: 'Published post') ?><?php endif; ?></th>
              <td><?= e($post['label'] . ' · @' . $post['handle']) ?></td>
              <td><?= e($post['published_label']) ?></td>
              <td><?= ta_toolkit_number($post['preview']['views'] ?? null) ?></td>
              <td><?= ta_toolkit_number($post['preview']['likes'] ?? null) ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table></div>
      <?php endif; ?>
    </section>
    <?php
}

function ta_toolkit_company(array $data): void
{
    ta_toolkit_kpis([
        'Customers'=>ta_toolkit_number($data['customers']),
        'Content posts this month'=>ta_toolkit_number($data['posts']),
        'Reported views'=>ta_toolkit_number($data['views']),
        'Reported audience'=>$data['audience'] ? ta_toolkit_number(array_sum($data['audience'])) : '—',
    ]);
    ?>
    <div class="toolkit-columns">
      <?php ta_toolkit_table('Audience by platform', ['Platform','Audience'], array_map(
          fn($platform, $count) => [$platform, ta_toolkit_number($count)], array_keys($data['audience']), array_values($data['audience'])));
      ta_toolkit_table('Recent activity', ['Activity','By','Date'], array_map(
          fn($row) => [$row['summary'], $row['user'], $row['created_at']], $data['activity'])); ?>
    </div>
    <?php
    $trends = $data['trends'] ?? [];
    if ($trends) {
        ?><div class="toolkit-columns"><?php
        foreach (['publishing'=>'Daily publishing activity', 'customers'=>'Daily customer signups'] as $key => $title) {
            if (!isset($trends[$key])) continue;
            ta_toolkit_table($title, ['Date','Count'], array_map(fn($point) => [$point['day'], $point['count']], array_reverse($trends[$key]['daily'])));
        }
        ?></div><?php
    }
    ta_toolkit_link_table('Recent published content', $data['recent_posts']);
}

function ta_toolkit_social_overview(array $data): void
{
    $planning = $data['planning'] ?? null;
    if ($planning) {
        ta_toolkit_kpis([
            'Scheduled this month'=>$planning['month_total'], 'Published this month'=>$planning['month_done'],
            'Overdue'=>$planning['past_due'], 'Upcoming this week'=>$planning['upcoming'],
        ]);
    }
    ta_toolkit_link_table('Recent published content', array_slice($data['published_feed'], 0, 12));
    ta_toolkit_table('Connected profiles', ['Profile','Platform','Audience','Change'], array_map(
        fn($account) => ['@' . $account['handle'], $account['label'], ta_toolkit_number($account['followers']), ta_toolkit_number($account['growth'])],
        $data['accounts']));
}

function ta_toolkit_publishing(array $data, array $platforms, array $team, string $today): void
{
    $posts = $data['posts.list']['posts'] ?? [];
    $done = count(array_filter($posts, fn($post) => $post['done']));
    $late = count(array_filter($posts, fn($post) => !$post['done'] && $post['date'] < $today));
    ta_toolkit_kpis(['Scheduled posts'=>count($posts), 'Published'=>$done, 'Overdue'=>$late]);
    ta_toolkit_table('Publishing schedule', ['Post','Date','Platform','Status','Assignee','Views'], array_map(
        fn($post) => [$post['title'], trim($post['date'] . ' ' . ($post['time'] ?? '')), $platforms[$post['platform_id']] ?? '—',
            ucfirst(str_replace('_',' ',$post['status'])), $team[$post['assignee_id']] ?? ($post['owner'] ?: 'Unassigned'), ta_toolkit_number($post['tracking']['views'] ?? null)], $posts));
    ta_toolkit_table('Monthly checklist', ['Item','Date','Platform','Status'], array_map(
        fn($item) => [$item['title'], $item['post']['date'] ?? null, $platforms[$item['platform_id']] ?? '—', !empty($item['post']['done']) ? 'Complete' : 'Open'],
        $data['monthly.list']['items'] ?? []));
    $days = $data['posts.list']['days_off'] ?? [];
    if ($days) ta_toolkit_table('Days off', ['Date','Reason'], array_map(
        fn($key, $day) => [is_array($day) ? ($day['date'] ?? $day['off_date'] ?? $key) : $key, is_array($day) ? ($day['reason'] ?? null) : $day], array_keys($days), array_values($days)));
}

function ta_toolkit_audience_chart(array $points, string $color): void
{
    if (count($points) < 2) {
        echo '<p class="toolkit-audience-muted">More snapshots are needed to chart this period.</p>';
        return;
    }
    $first = array_key_first($points);
    $last = array_key_last($points);
    $minimum = min($points);
    $span = max(1, max($points) - $minimum);
    $start = strtotime($first);
    $duration = max(1, strtotime($last) - $start);
    $coordinates = [];
    foreach ($points as $date => $count) {
        $x = 5 + 630 * (strtotime($date) - $start) / $duration;
        $y = 136 - 126 * ($count - $minimum) / $span;
        $coordinates[] = sprintf('%.2F,%.2F', $x, $y);
    }
    $line = implode(' ', $coordinates);
    $delta = $points[$last] - $points[$first];
    ?>
    <svg viewBox="0 0 640 146" preserveAspectRatio="none" class="toolkit-audience-chart" role="img"
         aria-label="<?= e(date('M j', $start) . ' to ' . date('M j', strtotime($last)) . ', ' . ta_toolkit_number($delta) . ' change') ?>"
         style="color:<?= e($color) ?>">
      <polygon points="5,146 <?= e($line) ?> 635,146" fill="currentColor" opacity=".12"/>
      <polyline points="<?= e($line) ?>" fill="none" stroke="currentColor" stroke-width="2" vector-effect="non-scaling-stroke"/>
    </svg>
    <div class="toolkit-audience-chart-labels"><time datetime="<?= e($first) ?>"><?= e(date('M j', $start)) ?></time><strong><?= $delta > 0 ? '+' : '' ?><?= e(ta_toolkit_number($delta)) ?> in period</strong><time datetime="<?= e($last) ?>"><?= e(date('M j', strtotime($last))) ?></time></div>
    <?php
}

function ta_toolkit_audience(array $data, string $today, int $days): void
{
    $accounts = $data['socials.list']['accounts'] ?? [];
    $known = array_filter($accounts, static fn($account) => isset($account['followers']));
    $first = date('Y-m-d', strtotime($today . ' -' . ($days - 1) . ' days'));
    $events = $profiles = $latest = $history = [];
    foreach ($accounts as $account) {
        $id = $account['id'];
        foreach ($account['history'] ?? [] as $point) {
            $date = $point['date'];
            $count = $point['followers'];
            $history[] = [$date, $account['label'], '@' . $account['handle'], ta_toolkit_number($count)];
            if (isset($account['followers']) && $date <= $today) {
                $events[$date][$id] = $count;
                if ($date >= $first) $profiles[$id][$date] = $count;
            }
        }
    }
    $events[$first] ??= [];
    ksort($events);
    $combined = [];
    foreach ($events as $date => $counts) {
        $latest = array_replace($latest, $counts);
        if ($known && $date >= $first && count($latest) === count($known)) $combined[$date] = array_sum($latest);
    }
    usort($history, static fn($a, $b) => strcmp($b[0], $a[0]) ?: strcmp($a[1], $b[1]));
    ?>
    <div class="toolkit-audience-row"><h2>Current audience</h2><a class="btn" href="<?= e(ta_toolkit_href('social-overview')) ?>">Connected profiles <?= icon('arrow') ?></a></div>
    <section class="panel toolkit-audience-card toolkit-audience-hero">
      <div class="toolkit-audience-row">
        <div><p>Combined followers and subscribers</p><strong class="toolkit-audience-total"><?= e(ta_toolkit_number($known ? array_sum(array_column($known, 'followers')) : null)) ?></strong></div>
        <nav class="toolkit-audience-range" aria-label="Audience trend range">
        <?php foreach ([7, 30] as $range): ?><a class="btn sm" href="<?= e(ta_toolkit_href('audience', ['days'=>$range])) ?>" <?= $range === $days ? 'aria-current="true"' : '' ?>><?= $range ?>D</a><?php endforeach; ?>
        </nav>
      </div>
      <p><?= count($known) ?> of <?= count($accounts) ?> connected profiles reporting · People may follow more than one platform.</p>
      <?php ta_toolkit_audience_chart($combined, '#56e5d4'); ?>
    </section>
    <?php if ($accounts): ?>
    <h2>Growth by profile</h2>
    <div class="toolkit-audience-grid">
      <?php foreach ($accounts as $account):
          $points = $profiles[$account['id']] ?? [];
          ksort($points);
          $color = ['instagram'=>'#efa56b', 'x'=>'#76b6ff', 'youtube'=>'#ff7279'][$account['platform']] ?? '#56e5d4';
          $title = !empty($account['name']) ? $account['name'] : '@' . $account['handle'];
          $url = (string)($account['url'] ?? '');
      ?>
        <section class="panel toolkit-audience-card">
          <div class="toolkit-audience-row"><span class="toolkit-audience-platform"><?= e($account['label']) ?></span><?php if (parse_url($url, PHP_URL_SCHEME) === 'https'): ?><a href="<?= e($url) ?>" target="_blank" rel="noopener noreferrer">Public profile <?= icon('external') ?></a><?php endif; ?></div>
          <h3><?= e($title) ?></h3>
          <strong class="toolkit-audience-total"><?= e(ta_toolkit_number($account['followers'])) ?></strong>
          <p><?= e($account['metric'] ?? 'Followers') ?></p>
          <?php ta_toolkit_audience_chart($points, $color); ?>
        </section>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
    <?php ta_toolkit_table('Snapshot history', ['Date','Platform','Profile','Followers / subscribers'], array_slice($history, 0, 60)); ?>
    <?php
}

function ta_toolkit_reports(array $report, array $platforms, array $team): void
{
    $totals = $report['totals'];
    ta_toolkit_kpis(['Scheduled'=>$totals['total'], 'Published'=>$totals['done'], 'On time'=>$totals['on_time'], 'Consistency streak'=>$report['streak'] . ' days']);
    $counts = static fn($row): array => [$row['total'], $row['done'], $row['on_time'], $row['overdue']];
    $columns = ['Scheduled','Published','On time','Overdue'];
    ta_toolkit_table('By platform', ['Platform', ...$columns], array_map(fn($row) => [$platforms[$row['platform_id']] ?? '—', ...$counts($row)], $report['platforms']));
    ta_toolkit_table('By assignee', ['Assignee', ...$columns], array_map(fn($row) => [$team[$row['user_id']] ?? 'Unassigned', ...$counts($row)], $report['users']));
    ta_toolkit_table('By content type', ['Type','Platform', ...$columns], array_map(fn($row) => [$row['type'], $platforms[$row['platform_id']] ?? '—', ...$counts($row)], $report['types']));
    ta_toolkit_table('Daily performance', ['Date', ...$columns], array_map(fn($day, $row) => [$day, ...$counts($row)], array_keys($report['days']), array_values($report['days'])));
}

function ta_toolkit_customers(array $report): void
{
    ta_toolkit_kpis(['Signups in range'=>ta_toolkit_number($report['total']),
        'Average daily signups'=>$report['average'] ?? '—', 'Data through'=>$report['coverage'] ?? '—']);
    ta_toolkit_table('Campaigns', ['Campaign','Starts','Ends'], array_map(
        fn($row) => [$row['name'], $row['from'], $row['to'] ?: 'Ongoing'], $report['campaigns']));
    ta_toolkit_table('Daily signups', ['Date','Signups'], array_map(fn($row) => [$row['day'], $row['count']], $report['daily']));
    ta_toolkit_table('Customer records', ['Customer email','Product','Status','Interval','Signed up','Renewal','Cancellation'], array_map(
        fn($row) => [$row['email'] ?: '—', $row['product'], $row['status'], $row['billing_interval'], $row['signup_date'], $row['renewal_date'], $row['cancellation_date']], $report['records']));
}

function ta_toolkit_creators(array $data, bool $tracking): void
{
    $creators = $data['creators'];
    if (!$tracking) {
        ta_toolkit_table('Creator overview', ['Creator','Platform','Status','Promotions','Tasks complete'], array_map(
        fn($row) => [$row['name'], $row['platform'], $row['status'], count($row['posts']),
            count(array_filter($row['tasks'], fn($task) => $task['done'])) . ' / ' . count($row['tasks'])], $creators));
        return;
    }
    if (!$creators) ta_toolkit_table('Creator tracking', ['Creator'], []);
    foreach ($creators as $creator):
        ?>
        <details class="panel toolkit-creator">
          <summary><?= e($creator['name']) ?> <small><?= e($creator['platform']) ?></small></summary>
          <?php if ($creator['note'] !== ''): ?><p class="hint"><?= nl2br(e($creator['note'])) ?></p><?php endif; ?>
          <?php
          ta_toolkit_table('Promotions', ['Type','Published','Views','Grade','Notes'], array_map(
              fn($row) => [$row['type'], $row['post_date'], ta_toolkit_number($row['views']), $row['grade'], $row['notes']], $creator['posts']));
          ta_toolkit_table('Monthly finances', ['Month','Sales','Revenue','Retainer','Commission','Costs'], array_map(
              fn($row) => [$row['month'], $row['sales'], $row['revenue'], $row['retainer'], $row['commission'], $row['costs']], $creator['months']));
          ta_toolkit_table('Tasks', ['Task','Status','Starts','Ends'], array_map(
              fn($row) => [$row['title'], $row['done'] ? 'Done' : 'Open', $row['start_date'], $row['end_date']], $creator['tasks']));
          ?>
        </details>
        <?php
    endforeach;
}

function ta_toolkit_workspace(array $data, array $platforms, array $platformRows, string $section): void
{
    if ($section === 'team') {
        ta_toolkit_table('Team', ['Name','Role','Title','Status','Assigned posts','Published'], array_map(
            fn($row) => [$row['name'], $row['role_name'], $row['title'], $row['active'] ? 'Active' : 'Inactive', $row['stats']['total'], $row['stats']['done']],
            $data['users.list']['users'] ?? []));
        ta_toolkit_table('Roles', ['Role','Description','Level'], array_map(
            fn($row) => [$row['name'], $row['description'] ?? null, $row['level'] ?? $row['rank'] ?? null], $data['roles.list']['roles'] ?? $data['users.list']['roles'] ?? []));
    } elseif ($section === 'platforms') {
        ta_toolkit_table('Platforms', ['Platform','Audience metric','Status'], array_map(
            fn($row) => [$row['name'], $row['metric_label'], $row['active'] ? 'Active' : 'Hidden'], $platformRows));
        ta_toolkit_table('Daily slots', ['Platform','Type','Days','Status'], array_map(
            fn($row) => [$platforms[$row['platform_id']] ?? '—', $row['type'], implode(', ', array_map(fn($day) => ['Sun','Mon','Tue','Wed','Thu','Fri','Sat'][$day] ?? '—', $row['days'])), $row['active'] ? 'Active' : 'Off'],
            $data['templates.get']['slots']));
        ta_toolkit_table('Monthly templates', ['Item','Platform','Type','Day of month'], array_map(
            fn($row) => [$row['title'], $platforms[$row['platform_id']] ?? '—', $row['type'], $row['day_of_month']], $data['templates.get']['monthly']));
    } else {
        ta_toolkit_table('Activity log', ['Event','By','Date'], array_map(
            fn($row) => [$row['summary'], $row['user'], $row['created_at']], $data['activity.list']['rows']));
    }
}

function ta_toolkit_render(array $payload, int $audienceDays = 30): void
{
    $section = $payload['section'];
    $data = $payload['data'];
    $platforms = array_column($payload['platforms'], 'name', 'id');
    $team = array_column($payload['team'], 'name', 'id');
    match ($section) {
        'company' => ta_toolkit_company($data['company.overview']),
        'social-overview' => ta_toolkit_social_overview($data['socials.list']),
        'publishing' => ta_toolkit_publishing($data, $platforms, $team, $payload['today']),
        'published' => ta_toolkit_link_table('Published content', $data['socials.calendar']['items']),
        'audience' => ta_toolkit_audience($data, $payload['today'], $audienceDays),
        'reports' => ta_toolkit_reports($data['reports.get'], $platforms, $team),
        'customers' => ta_toolkit_customers($data['customers.report']),
        'creator-prospecting' => ta_toolkit_table('Creator prospects', ['Creator','Stage','Market','Subscribers'], array_map(
            fn($row) => [$row['name'], $row['stage'], $row['details']['market'] ?? '—', ta_toolkit_number($row['details']['subs'] ?? null)],
            $data['creators.prospects']['prospects'] ?? [])),
        'creators', 'creator-tracking' => ta_toolkit_creators($data['creators.list'], $section === 'creator-tracking'),
        default => ta_toolkit_workspace($data, $platforms, $payload['platforms'], $section),
    };
}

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

function ta_toolkit_audience(array $data, array $platforms): void
{
    ta_toolkit_table('Connected profiles', ['Profile','Platform','Audience','Change','Posts','Views','Last synced'], array_map(
        fn($account) => ['@' . $account['handle'], $account['label'], ta_toolkit_number($account['followers']),
            ta_toolkit_number($account['growth'] ?? null), ta_toolkit_number($account['posts'] ?? null),
            ta_toolkit_number($account['views'] ?? null), $account['last_synced'] ?? null], $data['socials.list']['accounts'] ?? []));
    $history = [];
    foreach (array_slice($data['metrics.get']['history'] ?? [], 0, 30) as $entry) {
        foreach ($entry['values'] as $id => $value) {
            $history[] = [$entry['date'], $platforms[$id] ?? '—', ta_toolkit_number($value), $entry['note']];
        }
    }
    ta_toolkit_table('Recent audience snapshots', ['Date','Platform','Audience','Notes'], $history);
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

function ta_toolkit_render(array $payload): void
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
        'audience' => ta_toolkit_audience($data, $platforms),
        'reports' => ta_toolkit_reports($data['reports.get'], $platforms, $team),
        'customers' => ta_toolkit_customers($data['customers.report']),
        'creators', 'creator-tracking' => ta_toolkit_creators($data['creators.list'], $section === 'creator-tracking'),
        default => ta_toolkit_workspace($data, $platforms, $payload['platforms'], $section),
    };
}

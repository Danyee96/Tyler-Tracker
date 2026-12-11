<?php
defined('FL') or exit;

function fluence_creator_directory(array $creators, string $month): void
{
    ?>
    <section class="panel personal-analytics toolkit-table">
      <div class="personal-panel-heading"><h2>Creator directory</h2></div>
      <?php if (!$creators): ?><p class="toolkit-table-empty">No creators recorded in Fluence.</p><?php else: ?>
      <div class="mtable-wrap"><table class="mtable">
        <thead><tr><th scope="col">Creator</th><th scope="col">Phase</th><th scope="col">Progress</th><th scope="col">Revenue</th><th scope="col">Subscribers</th><th scope="col">Last meeting</th></tr></thead>
        <tbody>
          <?php foreach ($creators as $row): ?>
            <tr>
              <th scope="row"><a href="<?= e(fluence_href('creator-overview', ['creator'=>$row['id'],'month'=>$month])) ?>"><?= e($row['name']) ?> <?= icon('arrow') ?></a><?php if (!$row['active']): ?> <small>Disabled</small><?php endif; ?></th>
              <td><?= e($row['current']['label']) ?></td><td><?= (int)$row['overall'] ?>%</td>
              <td><?= $row['rev'] === null ? '—' : '$' . ta_toolkit_number($row['rev']) ?></td>
              <td><?= ta_toolkit_number($row['subs']) ?></td><td><?= e($row['lastMeeting'] ?: '—') ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table></div>
      <?php endif; ?>
    </section>
    <?php
}

function fluence_goal_table(string $title, array $goals): void
{
    ta_toolkit_table($title, ['Goal','Result','Target','Progress'], array_map(
        fn($goal) => [$goal['title'], $goal['current'] ?? null, $goal['target'] ?? null, ($goal['percent'] ?? 0) . '%'], $goals));
}

function fluence_path_rows(array $nodes, int $depth = 0): array
{
    $rows = [];
    foreach ($nodes as $task) {
        $rows[] = [str_repeat('↳ ', $depth) . $task['title'], $task['current'], $task['target'], $task['percent'] . '%'];
        array_push($rows, ...fluence_path_rows($task['children'], $depth + 1));
    }
    return $rows;
}

function fluence_render(array $payload): void
{
    $section = $payload['section'];
    $data = $payload['data'];
    if (in_array($section, FLUENCE_CREATOR_SECTIONS, true) && empty($payload['creator'])) {
        ?><div class="personal-empty"><?= icon('user') ?><strong>Choose a creator</strong><p>Select a Fluence creator to view this section.</p></div><?php
        return;
    }
    switch ($section) {
        case 'overview':
            $kpi = $data['kpi'];
            ta_toolkit_kpis(['Monthly revenue'=>'$'.ta_toolkit_number($kpi['rev']), 'Subscriber growth'=>ta_toolkit_number($kpi['subGrowth']),
                'Average progress'=>$kpi['avgProgress'] . '%', 'Creators reporting'=>$kpi['logged'] . ' / ' . $kpi['active']]);
            fluence_creator_directory(array_slice($data['creators'], 0, 6), $payload['month']);
            break;
        case 'directory':
            fluence_creator_directory($data['creators'], $payload['month']);
            break;
        case 'activity':
            ta_toolkit_table('Recent activity', ['Creator','Activity','By','When'], array_map(
                fn($row) => [$row['creator'], $row['text'], $row['actor'], $row['ago']], $data['activity']));
            break;
        case 'creator-overview':
            $overview = $data['overview'];
            ta_toolkit_kpis(['All-time revenue'=>'$'.ta_toolkit_number($overview['revenue']),
                'Latest subscribers'=>ta_toolkit_number($overview['latest']['subscribers']['value'] ?? null),
                'Path progress'=>$overview['progress']['overall'] . '%', 'Meetings logged'=>$overview['meetings']['total']]);
            if ($overview['vision'] !== '') {
                ?><section class="panel personal-analytics toolkit-table"><div class="personal-panel-heading"><h2>Overall vision</h2></div><p class="toolkit-table-empty"><?= nl2br(e($overview['vision'])) ?></p></section><?php
            }
            fluence_goal_table('Overall goals', $overview['goals']);
            ta_toolkit_table('Roadmap phases', ['Phase','Progress'], array_map(fn($phase) => [$phase['label'], $phase['pct'] . '%'], $overview['progress']['phases']));
            break;
        case 'monthly':
            if ($data['focus'] !== '') {
                ?><section class="panel personal-analytics toolkit-table"><div class="personal-panel-heading"><h2>Monthly focus</h2></div><p class="toolkit-table-empty"><?= nl2br(e($data['focus'])) ?></p></section><?php
            }
            $entry = $data['entry'];
            ta_toolkit_kpis(['Sponsor revenue'=>$entry ? '$'.ta_toolkit_number($entry['spon']) : '—', 'Product revenue'=>$entry ? '$'.ta_toolkit_number($entry['info']) : '—',
                'Subscribers'=>ta_toolkit_number($entry['subs'] ?? null), 'Income streams'=>ta_toolkit_number($entry['streams'] ?? null)]);
            ta_toolkit_table('Monthly history', ['Month','Sponsor revenue','Product revenue','Subscribers','Income streams','Last meeting'], array_map(
                fn($row) => [$row['month'], '$'.ta_toolkit_number($row['spon']), '$'.ta_toolkit_number($row['info']), ta_toolkit_number($row['subs']), $row['streams'], $row['meeting']], $data['history']));
            break;
        case 'goals':
            fluence_goal_table('Monthly goals', $data['monthly']);
            fluence_goal_table('Overall goals', $data['overall']);
            foreach ($data['path'] as $phase) {
                ta_toolkit_table($phase['title'] . ' · ' . $phase['percent'] . '%', ['Task','Result','Target','Progress'], fluence_path_rows($phase['tasks']));
            }
            ta_toolkit_table('Monthly notes', ['Phase or task','Note'], array_map(fn($row) => [str_replace(['task:', '_'], ['',' '], $row['phase_key']), $row['notes']], $data['notes']));
            break;
        case 'meetings':
            ta_toolkit_table('Meeting logs', ['Date','Attendees','Discussion','Action items','Logged by'], array_map(
                fn($row) => [$row['meeting_date'], $row['attendees'], $row['discussion'], $row['actionables'], $row['author']], $data['meetings']));
            break;
        case 'feedback':
            ta_toolkit_table('Monthly feedback', ['Author','Feedback','Role','When'], array_map(
                fn($row) => [$row['author'], $row['body'], role_label($row['role']), $row['ago']], $data['feedback']));
            break;
        case 'social':
            ta_toolkit_table('Linked social accounts', ['Profile','Platform','Audience','Change','Posts','Views','Last synced'], array_map(
                fn($row) => ['@'.$row['handle'], $row['label'], ta_toolkit_number($row['followers']), ta_toolkit_number($row['growth']), $row['posts'], ta_toolkit_number($row['views']), $row['lastSynced']], $data['channels']));
            $history = [];
            foreach ($data['channels'] as $account) foreach ($account['history'] as $day) {
                $history[] = [$day['date'], $account['label'] . ' · @' . $account['handle'], ta_toolkit_number($day['followers'])];
            }
            ta_toolkit_table('Audience history', ['Date','Profile','Audience'], $history);
            break;
        case 'users':
            ta_toolkit_table('Fluence users', ['Name','Role','Status','Last sign-in'], array_map(
                fn($row) => [$row['name'], role_label($row['role']), $row['is_active'] ? 'Active' : 'Disabled', $row['last_login']], $data['users']));
            break;
    }
}

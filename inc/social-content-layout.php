<?php
defined('FL') or exit;

const SOCIAL_CONTENT_SORTS = ['newest'=>'Newest first', 'oldest'=>'Oldest first', 'views'=>'Most views', 'likes'=>'Most likes'];
const SOCIAL_CONTENT_KINDS = ['Post', 'Video', 'Short', 'Stream', 'Reel', 'Carousel', 'Photo post'];

function social_content_filters(array $input): array
{
    $sort = is_string($input['sort'] ?? null) ? $input['sort'] : '';
    $kind = is_string($input['kind'] ?? null) ? $input['kind'] : '';
    return [
        'sort'=>isset(SOCIAL_CONTENT_SORTS[$sort]) ? $sort : 'newest',
        'kind'=>in_array($kind, SOCIAL_CONTENT_KINDS, true) ? $kind : '',
        'q'=>is_string($input['q'] ?? null) ? mb_substr(trim($input['q']), 0, 100) : '',
        'page'=>max(1, min(10000, filter_var($input['page'] ?? 1, FILTER_VALIDATE_INT) ?: 1)),
    ];
}

function social_content_page_url(array $account, array $filters): string
{
    $params = ['platform'=>$account['platform'], 'profile'=>$account['handle']] + $filters;
    return 'personal-accounts.php?' . http_build_query($params) . '#published-content';
}

function social_content_panel(array $account, array $filters): void
{
    $id = (int)$account['id'];
    $job = q('SELECT * FROM social_content_jobs WHERE account_id=?', [$id])->fetch() ?: [];
    $condition = 'account_id=?';
    $params = [$id];
    if ($filters['kind'] !== '') {
        $condition .= ' AND kind=?';
        $params[] = $filters['kind'];
    }
    if ($filters['q'] !== '') {
        $condition .= " AND LOWER(caption) LIKE ? ESCAPE '!'";
        $params[] = '%' . strtr(mb_strtolower($filters['q']), ['!'=>'!!', '%'=>'!%', '_'=>'!_']) . '%';
    }
    $sort = match ($filters['sort']) {
        'oldest' => 'published_at IS NULL, published_at ASC, external_id ASC',
        'views' => 'views IS NULL, views DESC, published_at DESC, external_id DESC',
        'likes' => 'likes IS NULL, likes DESC, published_at DESC, external_id DESC',
        default => 'published_at IS NULL, published_at DESC, external_id DESC',
    };
    $pageSize = 20;
    $count = (int)q("SELECT COUNT(*) FROM social_content WHERE $condition", $params)->fetchColumn();
    $lastPage = max(1, (int)ceil($count / $pageSize));
    $page = min($filters['page'], $lastPage);
    $offset = ($page - 1) * $pageSize;
    $posts = q("SELECT * FROM social_content WHERE $condition ORDER BY $sort LIMIT $pageSize OFFSET $offset", $params)->fetchAll();
    $kinds = q('SELECT DISTINCT kind FROM social_content WHERE account_id=? ORDER BY kind', [$id])->fetchAll(PDO::FETCH_COLUMN);
    $state = match (true) {
        !social_enabled() => 'Setup required',
        !empty($job['last_error']) => 'Retry scheduled',
        !empty($job['run_id']) => 'Syncing…',
        !empty($job['last_synced']) => 'Synced',
        default => 'Waiting for first sync',
    };
    $show = static fn($value): string => $value === null ? '—' : number_format((int)$value);
    $metricLabels = ['views'=>'Views', 'likes'=>'Likes', 'comments'=>$account['platform'] === 'x' ? 'Replies' : 'Comments',
        'shares'=>$account['platform'] === 'x' ? 'Reposts' : 'Shares', 'saves'=>'Saves'];
    $timezone = new DateTimeZone(date_default_timezone_get());
    ?>
    <div class="content-heading">
      <div><h2>Posts &amp; videos</h2><p><?= $count ?> <?= $filters['kind'] !== '' || $filters['q'] !== '' ? 'matching items' : 'tracked items' ?></p></div>
      <span class="social-status"><?= e($state) ?></span>
    </div>
    <?php if (!empty($job['last_error'])): ?><p class="social-error" role="status"><?= e($job['last_error']) ?></p><?php endif; ?>
    <?php if (!empty($job['last_synced'])): ?><p class="hint">Last content sync <time datetime="<?= e(str_replace(' ', 'T', $job['last_synced'])) ?>"><?= e(date('M j, Y · g:i A', strtotime($job['last_synced']))) ?></time></p><?php endif; ?>
    <?php if ($kinds || $filters['q'] !== '' || $filters['kind'] !== ''): ?>
      <form class="content-filters" action="personal-accounts.php#published-content" method="get">
        <input type="hidden" name="platform" value="<?= e($account['platform']) ?>">
        <input type="hidden" name="profile" value="<?= e($account['handle']) ?>">
        <label>Search content<input type="search" class="field" placeholder="Search titles and captions" name="q" value="<?= e($filters['q']) ?>" maxlength="100"></label>
        <label>Type<select class="field" name="kind"><option value="">All types</option>
          <?php foreach (array_unique(array_filter(array_merge($kinds, [$filters['kind']]))) as $kind): ?>
            <option value="<?= e($kind) ?>" <?= $filters['kind'] === $kind ? 'selected' : '' ?>><?= e($kind) ?></option>
          <?php endforeach; ?>
        </select></label>
        <label>Sort by<select class="field" name="sort">
          <?php foreach (SOCIAL_CONTENT_SORTS as $key => $label): ?>
            <option value="<?= e($key) ?>" <?= $filters['sort'] === $key ? 'selected' : '' ?>><?= e($label) ?></option>
          <?php endforeach; ?>
        </select></label>
        <button class="btn sm" type="submit">Apply</button>
      </form>
    <?php endif; ?>
    <?php if (!$posts): ?>
      <p class="content-empty"><?= $kinds ? 'No posts match these filters.' : (social_enabled() ? 'Posts and videos will appear here when the provider returns public content.' : 'Connect Apify to collect this profile’s posts and videos.') ?></p>
    <?php else: ?>
      <p class="hint">A dash means the platform didn’t return that metric. Dates marked “Approx.” come from relative publish dates.</p>
      <div class="mtable-wrap">
        <table class="mtable content-table" role="table">
          <thead role="rowgroup"><tr role="row"><th scope="col" role="columnheader">Content</th><th scope="col" role="columnheader">Published</th><?php foreach ($metricLabels as $label): ?><th scope="col" role="columnheader"><?= e($label) ?></th><?php endforeach; ?></tr></thead>
          <tbody role="rowgroup">
          <?php foreach ($posts as $post):
              $checked = date('M j, Y · g:i A', strtotime($post['checked_at']));
              $published = $post['published_at'] ? new DateTimeImmutable($post['published_at'], new DateTimeZone('UTC')) : null;
              if ($published && $post['date_precision'] === 'time') $published = $published->setTimezone($timezone);
          ?>
            <tr role="row">
              <th scope="row" role="rowheader"><a href="<?= e($post['url']) ?>" target="_blank" rel="noopener noreferrer"><?= e($post['caption'] === '' ? $post['kind'] : mb_strimwidth($post['caption'], 0, 160, '…')) ?> <?= icon('external') ?></a><small class="content-type"><?= e($post['kind']) ?></small></th>
              <td role="cell" class="content-date"><?php if ($published): ?><time datetime="<?= e($post['date_precision'] === 'time' ? $published->format(DATE_ATOM) : $published->format('Y-m-d')) ?>" title="<?= e($published->format($post['date_precision'] === 'time' ? 'M j, Y · g:i A T' : 'M j, Y')) ?>"><?= $post['date_precision'] === 'approximate' ? 'Approx. ' : '' ?><?= e($published->format('M j, Y')) ?></time><?php else: ?>—<?php endif; ?></td>
              <?php foreach ($metricLabels as $metric => $label): ?>
                <td role="cell" class="content-metric content-<?= e($metric) ?>" data-label="<?= e($label) ?>" title="<?= e('Post checked ' . $checked) ?>"><?= $show($post[$metric]) ?></td>
              <?php endforeach; ?>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <nav class="content-pages" aria-label="Published content pages">
        <?php if ($page > 1): ?><a class="btn sm" href="<?= e(social_content_page_url($account, ['page'=>$page - 1] + $filters)) ?>">Previous</a><?php endif; ?>
        <span><?= $offset + 1 ?>–<?= $offset + count($posts) ?> of <?= $count ?></span>
        <?php if ($page < $lastPage): ?><a class="btn sm" href="<?= e(social_content_page_url($account, ['page'=>$page + 1] + $filters)) ?>">Next</a><?php endif; ?>
      </nav>
    <?php endif; ?>
    <?php
}

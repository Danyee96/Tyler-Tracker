<?php
defined('FL') or exit;

const SOCIAL_CONTENT_BATCH = 30;
const SOCIAL_CONTENT_ACTORS = [
    'youtube' => 'streamers~youtube-channel-scraper',
    'instagram' => 'apify~instagram-post-scraper',
    'x' => 'apidojo~tweet-scraper',
    'tiktok' => 'clockworks~tiktok-profile-scraper',
];

function social_content_schema(bool $sqlite): array
{
    $id = $sqlite ? 'INTEGER' : 'INT UNSIGNED';
    $count = $sqlite ? 'INTEGER' : 'BIGINT UNSIGNED';
    $identifier = $sqlite ? 'VARCHAR(32)' : 'VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin';
    $engine = $sqlite ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4';
    return [
        "CREATE TABLE IF NOT EXISTS social_content_jobs (
            account_id $id PRIMARY KEY, run_id VARCHAR(80), locked_until DATETIME,
            next_check DATETIME, last_synced DATETIME, last_error VARCHAR(255),
            FOREIGN KEY (account_id) REFERENCES social_accounts(id) ON DELETE CASCADE
        )$engine",
        "CREATE TABLE IF NOT EXISTS social_content (
            account_id $id NOT NULL, external_id $identifier NOT NULL, kind VARCHAR(20) NOT NULL,
            caption VARCHAR(500) NOT NULL, url VARCHAR(255) NOT NULL, thumbnail_url TEXT, published_at DATETIME,
            date_precision VARCHAR(12), views $count, likes $count, comments $count,
            shares $count, saves $count, checked_at DATETIME NOT NULL,
            PRIMARY KEY (account_id,external_id),
            FOREIGN KEY (account_id) REFERENCES social_accounts(id) ON DELETE CASCADE
        )$engine",
        "CREATE TABLE IF NOT EXISTS social_content_views (
            account_id $id NOT NULL, external_id $identifier NOT NULL,
            snapshot_date CHAR(10) NOT NULL, views $count NOT NULL,
            PRIMARY KEY (account_id,external_id,snapshot_date),
            FOREIGN KEY (account_id,external_id) REFERENCES social_content(account_id,external_id) ON DELETE CASCADE
        )$engine",
    ];
}

function social_content_input(array $account): array
{
    return match ($account['platform']) {
        'youtube' => ['startUrls'=>[['url'=>$account['profile_url']]], 'maxResults'=>15, 'maxResultsShorts'=>10, 'maxResultStreams'=>5],
        'instagram' => ['username'=>[$account['handle']], 'resultsLimit'=>SOCIAL_CONTENT_BATCH],
        'x' => ['twitterHandles'=>[$account['handle']], 'maxItems'=>SOCIAL_CONTENT_BATCH, 'sort'=>'Latest'],
        'tiktok' => ['profiles'=>[$account['handle']], 'resultsPerPage'=>SOCIAL_CONTENT_BATCH],
    };
}

/** Preserve exact timestamps and distinguish provider-relative estimates from dated records. */
function social_content_date(mixed $value, int $reference): array
{
    if ((!is_string($value) && !is_int($value)) || $value === '') return [null, null];
    $value = trim((string)$value);
    $precision = 'time';
    if (preg_match('/^\d{10}$/D', $value)) {
        $timestamp = (int)$value;
    } elseif (preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)) {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('UTC'));
        $timestamp = $date && $date->format('Y-m-d') === $value ? $date->getTimestamp() : false;
        $precision = 'date';
    } elseif (preg_match('/^(?:Streamed )?(\d{1,4}) (hour|day|week|month|year)s? ago$/iD', $value, $parts)) {
        $timestamp = strtotime('-' . $parts[1] . ' ' . strtolower($parts[2]), $reference);
        $precision = 'approximate';
    } elseif (preg_match('/^(?:\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:?\d{2})|[a-z]{3} [a-z]{3} \d{1,2} \d{2}:\d{2}:\d{2} [+-]\d{4} \d{4})$/iD', $value)) {
        try {
            $date = new DateTimeImmutable($value, new DateTimeZone('UTC'));
            $errors = DateTimeImmutable::getLastErrors();
            $timestamp = $errors === false ? $date->getTimestamp() : false;
        } catch (Exception $e) {
            $timestamp = false;
        }
    } else {
        $timestamp = false;
    }
    if ($timestamp === false || $timestamp < 0 || $timestamp > $reference + 300) return [null, null];
    return [gmdate('Y-m-d H:i:s', $timestamp), $precision];
}

function social_content_thumbnail_url(string $platform, mixed $url): ?string
{
    if (!is_string($url) || strlen($url) > 4096 || !filter_var($url, FILTER_VALIDATE_URL)) return null;
    $parts = parse_url($url);
    if (($parts['scheme'] ?? '') !== 'https' || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])) return null;
    $host = strtolower($parts['host'] ?? '');
    $valid = match ($platform) {
        'youtube' => str_ends_with($host, '.ytimg.com'),
        'instagram' => str_ends_with($host, '.cdninstagram.com') || str_ends_with($host, '.fbcdn.net'),
        'x' => $host === 'pbs.twimg.com',
        'tiktok' => str_ends_with($host, '.tiktokcdn.com') || str_ends_with($host, '.tiktokcdn-us.com') || str_ends_with($host, '.tiktokcdn-eu.com'),
        default => false,
    };
    return $valid ? $url : null;
}

function social_content_parse(array $account, array $rows, int $reference): array
{
    $platform = $account['platform'];
    $items = [];
    foreach ($rows as $row) {
        if (!is_array($row) || !empty($row['error']) || !empty($row['errorCode']) || !empty($row['isUpcoming']) || !empty($row['isRetweet']) || !empty($row['retweeted_tweet']) || !empty($row['retweetedTweet'])) continue;
        $handle = match ($platform) {
            'youtube' => $row['channelUsername'] ?? $row['aboutChannelInfo']['channelUsername'] ?? '',
            'instagram' => $row['ownerUsername'] ?? '',
            'x' => $row['author']['userName'] ?? $row['author']['username'] ?? '',
            'tiktok' => $row['authorMeta']['name'] ?? $row['authorMeta']['uniqueId'] ?? '',
        };
        if (!is_string($handle) || strcasecmp(ltrim($handle, '@'), $account['handle']) !== 0) continue;
        $id = $platform === 'instagram' ? ($row['shortCode'] ?? '') : ($row['id'] ?? '');
        if (!is_string($id) && !is_int($id)) continue;
        $id = (string)$id;
        $format = match ($platform) {
            'youtube' => '/^[A-Za-z0-9_-]{11}$/D',
            'instagram' => '/^[A-Za-z0-9_-]{3,30}$/D',
            default => '/^[0-9]{1,25}$/D',
        };
        if (!preg_match($format, $id)) continue;

        $url = (string)($row['url'] ?? $row['webVideoUrl'] ?? '');
        $path = (string)parse_url($url, PHP_URL_PATH);
        $type = strtolower((string)($row['type'] ?? ''));
        $kind = match ($platform) {
            'youtube' => match (true) {
                str_starts_with($path, '/shorts/') || in_array($type, ['short', 'shorts'], true) => 'Short',
                str_starts_with($path, '/live/') || in_array($type, ['live', 'stream'], true) => 'Stream',
                default => 'Video',
            },
            'instagram' => match (true) {
                str_starts_with($path, '/reel/') || ($row['productType'] ?? '') === 'clips' => 'Reel',
                $type === 'video' => 'Video',
                $type === 'sidecar' => 'Carousel',
                default => 'Post',
            },
            'tiktok' => str_contains($path, '/photo/') || !empty($row['isSlideshow']) ? 'Photo post' : 'Video',
            'x' => 'Post',
        };
        $link = match ($platform) {
            'youtube' => $kind === 'Short' ? 'https://www.youtube.com/shorts/' . $id : 'https://www.youtube.com/watch?v=' . $id,
            'instagram' => 'https://www.instagram.com/' . ($kind === 'Reel' ? 'reel/' : 'p/') . $id . '/',
            'x' => 'https://x.com/' . $account['handle'] . '/status/' . $id,
            'tiktok' => 'https://www.tiktok.com/@' . $account['handle'] . ($kind === 'Photo post' ? '/photo/' : '/video/') . $id,
        };
        $rawDate = match ($platform) {
            'youtube' => $row['publishedAt'] ?? $row['date'] ?? null,
            'instagram' => $row['timestamp'] ?? null,
            'x' => $row['createdAt'] ?? null,
            'tiktok' => $row['createTimeISO'] ?? $row['createTime'] ?? null,
        };
        [$date, $precision] = social_content_date($rawDate, $reference);
        $metrics = match ($platform) {
            'youtube' => [$row['viewCount'] ?? null, $row['likes'] ?? $row['likeCount'] ?? null, $row['commentsCount'] ?? null, null, null],
            'instagram' => [social_count($row['videoViewCount'] ?? null) ?? $row['videoPlayCount'] ?? null, $row['likesCount'] ?? null, $row['commentsCount'] ?? null, $row['sharesCount'] ?? null, $row['savesCount'] ?? null],
            'x' => [$row['viewCount'] ?? null, $row['likeCount'] ?? null, $row['replyCount'] ?? null, $row['retweetCount'] ?? null, $row['bookmarkCount'] ?? null],
            'tiktok' => [$row['playCount'] ?? null, $row['diggCount'] ?? null, $row['commentCount'] ?? null, $row['shareCount'] ?? null, $row['collectCount'] ?? null],
        };
        $image = match ($platform) {
            'youtube' => $row['thumbnailUrl'] ?? null,
            'instagram' => $row['displayUrl'] ?? null,
            'x' => $row['extendedEntities']['media'][0]['media_url_https'] ?? $row['media'][0]['media_url_https'] ?? $row['media'][0]['url'] ?? null,
            'tiktok' => $row['videoMeta']['coverUrl'] ?? $row['videoMeta']['originalCoverUrl'] ?? null,
        };
        $caption = $row['title'] ?? $row['caption'] ?? $row['text'] ?? '';
        $items[$id] = [
            'external_id'=>$id, 'kind'=>$kind, 'caption'=>is_string($caption) ? mb_substr(trim($caption), 0, 500) : '',
            'url'=>$link, 'thumbnail_url'=>social_content_thumbnail_url($platform, $image), 'published_at'=>$date, 'date_precision'=>$precision,
        ] + array_combine(['views','likes','comments','shares','saves'], array_map('social_count', $metrics));
    }
    return $items;
}

function social_content_save(int $accountId, array $items, string $checkedAt): void
{
    foreach ($items as $item) {
        $observedViews = $item['views'];
        $old = q('SELECT * FROM social_content WHERE account_id=? AND external_id=?', [$accountId, $item['external_id']])->fetch();
        if ($old) {
            $precision = [''=>0, 'approximate'=>1, 'date'=>2, 'time'=>3];
            if ($precision[$old['date_precision'] ?? ''] >= $precision[$item['date_precision'] ?? '']) {
                $item['published_at'] = $old['published_at'];
                $item['date_precision'] = $old['date_precision'];
            }
            foreach (['views','likes','comments','shares','saves','thumbnail_url'] as $metric) {
                $item[$metric] ??= $old[$metric];
            }
            if ($item['caption'] === '') $item['caption'] = $old['caption'];
        }
        upsert('social_content', ['account_id','external_id'], $item + ['account_id'=>$accountId, 'checked_at'=>$checkedAt]);
        if ($observedViews !== null) {
            upsert('social_content_views', ['account_id','external_id','snapshot_date'], [
                'account_id'=>$accountId, 'external_id'=>$item['external_id'],
                'snapshot_date'=>substr($checkedAt, 0, 10), 'views'=>$observedViews,
            ]);
        }
    }
}

function social_content_step(array $account): bool
{
    if (!social_enabled() || !$account['is_active'] || !isset(PERSONAL_PROFILES[$account['platform']][$account['handle']])) return false;
    $id = (int)$account['id'];
    $insert = is_sqlite() ? ' ON CONFLICT(account_id) DO NOTHING' : ' ON DUPLICATE KEY UPDATE account_id=VALUES(account_id)';
    q('INSERT INTO social_content_jobs (account_id) VALUES (?)' . $insert, [$id]);
    $lease = social_time(90);
    $claimed = q('UPDATE social_content_jobs SET locked_until=? WHERE account_id=? AND (locked_until IS NULL OR locked_until<=?) AND (next_check IS NULL OR next_check<=?)',
        [$lease, $id, now(), now()])->rowCount();
    if (!$claimed) return false;

    $job = q('SELECT * FROM social_content_jobs WHERE account_id=?', [$id])->fetch();
    $runId = $job['run_id'];
    $terminal = false;
    try {
        if (!$runId) {
            $actor = SOCIAL_CONTENT_ACTORS[$account['platform']];
            $result = apify_request('POST', '/acts/' . $actor . '/runs', social_content_input($account), [
                'timeout'=>180, 'maxItems'=>SOCIAL_CONTENT_BATCH,
                'maxTotalChargeUsd'=>max(0.01, min(1, (float)(social_config()['content_max_run_cost_usd'] ?? 0.10))),
            ])['data'] ?? [];
            $runId = $result['id'] ?? '';
            if (!is_string($runId) || !preg_match('/^[A-Za-z0-9_-]{1,80}$/D', $runId)) throw new RuntimeException('Apify did not return a content job.');
            q('UPDATE social_content_jobs SET run_id=?, next_check=?, last_error=NULL WHERE account_id=? AND locked_until=?', [$runId, social_time(10), $id, $lease]);
            return true;
        }

        $run = apify_request('GET', '/actor-runs/' . $runId)['data'] ?? [];
        $status = $run['status'] ?? '';
        if (in_array($status, ['READY','RUNNING','TIMING-OUT','ABORTING'], true)) {
            q('UPDATE social_content_jobs SET next_check=? WHERE account_id=? AND locked_until=?', [social_time(10), $id, $lease]);
            return true;
        }
        if ($status !== 'SUCCEEDED') {
            $terminal = in_array($status, ['FAILED','TIMED-OUT','ABORTED'], true);
            throw new RuntimeException('The content sync did not complete. It will retry automatically.');
        }
        $dataset = $run['defaultDatasetId'] ?? '';
        if (!is_string($dataset) || !preg_match('/^[A-Za-z0-9_-]+$/D', $dataset)) {
            $terminal = true;
            throw new RuntimeException('Apify did not return a content dataset.');
        }
        $rows = apify_request('GET', '/datasets/' . $dataset . '/items', null, ['clean'=>'true', 'limit'=>SOCIAL_CONTENT_BATCH]);
        $finished = is_string($run['finishedAt'] ?? null) ? strtotime($run['finishedAt']) : false;
        $items = social_content_parse($account, $rows, $finished ?: time());
        if ($rows && !$items) {
            $terminal = true;
            throw new RuntimeException('Apify returned no matching public posts for this profile.');
        }

        db()->beginTransaction();
        $checked = now();
        $completed = q('UPDATE social_content_jobs SET run_id=NULL, next_check=?, last_synced=?, last_error=NULL WHERE account_id=? AND locked_until=? AND run_id=?',
            [social_time(social_interval()), $checked, $id, $lease, $runId])->rowCount();
        if ($completed) social_content_save($id, $items, $checked);
        db()->commit();
    } catch (Throwable $e) {
        if (db()->inTransaction()) db()->rollBack();
        if ($e instanceof PDOException) error_log('[social content] ' . $e->getMessage());
        $message = $e instanceof RuntimeException && !$e instanceof PDOException ? $e->getMessage() : 'Content could not sync. It will retry automatically.';
        q('UPDATE social_content_jobs SET last_error=?, next_check=?' . ($terminal ? ', run_id=NULL' : '') . ' WHERE account_id=? AND locked_until=?',
            [mb_substr($message, 0, 255), social_time(3600), $id, $lease]);
    } finally {
        q('UPDATE social_content_jobs SET locked_until=NULL WHERE account_id=? AND locked_until=?', [$id, $lease]);
    }
    return true;
}

function social_content_tick(int $owner, ?int $limit = null): int
{
    if (!social_enabled()) return 0;
    $processed = 0;
    $accounts = q("SELECT a.* FROM social_accounts a LEFT JOIN social_content_jobs j ON j.account_id=a.id
        WHERE a.creator_id=? AND a.is_active=1 AND a.sync_status<>'archived'
          AND (j.next_check IS NULL OR j.next_check<=?)
        ORDER BY CASE WHEN j.run_id IS NOT NULL THEN 0 ELSE 1 END, j.next_check, a.id", [$owner, now()])->fetchAll();
    foreach ($accounts as $account) {
        if (!social_content_step($account)) continue;
        $processed++;
        if ($limit !== null && $processed >= $limit) break;
    }
    return $processed;
}

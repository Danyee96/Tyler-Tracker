<?php
require __DIR__ . '/custom-plans.php';
require __DIR__ . '/../inc/personal-accounts.php';
require __DIR__ . '/../inc/social-content-layout.php';

$CONFIG['apify'] = ['token'=>'fixture-token'];
$owner = personal_accounts_owner();
$accounts = personal_accounts_by_profile(social_accounts($owner));
$reference = strtotime('2026-12-10T12:00:00Z');
$fixtures = [
    'youtube'=>['id'=>'StockClip01', 'channelUsername'=>'TylerHillStocks', 'title'=>'Weekly market recap', 'type'=>'short', 'date'=>'2 days ago', 'viewCount'=>1500, 'likes'=>24, 'thumbnailUrl'=>'https://i.ytimg.com/vi/StockClip01/hqdefault.jpg'],
    'instagram'=>['shortCode'=>'ReelTest123', 'ownerUsername'=>'tylerhillunlocked', 'caption'=>'Creator Q&A', 'productType'=>'clips', 'timestamp'=>'2026-12-09T12:00:00Z', 'videoPlayCount'=>800, 'displayUrl'=>'https://scontent.cdninstagram.com/post.jpg', 'likesCount'=>0, 'commentsCount'=>3],
    'x'=>['id'=>'123456', 'author'=>['userName'=>'tylerhill'], 'text'=>'Market outlook', 'createdAt'=>'Wed Dec 09 12:00:00 +0000 2026', 'viewCount'=>300, 'replyCount'=>2, 'bookmarkCount'=>4, 'extendedEntities'=>['media'=>[['media_url_https'=>'https://pbs.twimg.com/media/post.jpg']]]],
    'tiktok'=>['id'=>'123457', 'authorMeta'=>['name'=>'tyler_hill28'], 'text'=>'Daily recap', 'createTime'=>strtotime('2026-12-09T09:00:00Z'), 'playCount'=>500, 'diggCount'=>12, 'shareCount'=>4, 'videoMeta'=>['coverUrl'=>'https://p16.tiktokcdn.com/post.jpg']],
];
$expected = ['youtube'=>[1500,'Short','approximate'], 'instagram'=>[800,'Reel','time'], 'x'=>[300,'Post','time'], 'tiktok'=>[500,'Video','time']];
foreach ($fixtures as $platform => $fixture) {
    $account = reset($accounts[$platform]);
    $items = array_values(social_content_parse($account, [$fixture], $reference));
    check(count($items) === 1, "$platform post missing");
    $item = $items[0];
    check([$item['views'], $item['kind'], $item['date_precision']] === $expected[$platform], "$platform metrics or date were mapped incorrectly");
    check($item['thumbnail_url'] !== null, "$platform thumbnail missing");
    $other = $account;
    $other['handle'] = 'different_profile';
    check(!social_content_parse($other, [$fixture], $reference), "$platform imported another profile’s content");
}
check(social_content_thumbnail_url('tiktok', 'https://tiktokcdn.com.invalid/preview.jpg') === null, 'Unsafe thumbnail host was accepted');
check(social_content_date('2026-02-31', $reference) === [null,null], 'Invalid date was accepted');

$account = $accounts['youtube']['tylerhillstocks'];
$id = (int)$account['id'];
$starts = 0;
$nextViews = 1500;
$fail = false;
$GLOBALS['social_test_transport'] = static function ($method, $path, $body, $query) use (&$starts, &$nextViews, &$fail, $fixtures) {
    if ($method === 'POST') {
        $starts++;
        check($query['maxItems'] === SOCIAL_CONTENT_BATCH && $body['maxResultsShorts'] > 0, 'Content run missing bounded video and Shorts inputs');
        return [201, ['data'=>['id'=>'content_fixture']]];
    }
    if ($path === '/actor-runs/content_fixture') return [200, ['data'=>['status'=>'SUCCEEDED','defaultDatasetId'=>'posts_fixture','finishedAt'=>'2026-12-10T12:00:00Z']]];
    if ($fail) return [503, []];
    $post = $fixtures['youtube'];
    $post['viewCount'] = $nextViews;
    if ($starts > 1) unset($post['likes'], $post['thumbnailUrl']);
    return [200, [$post]];
};
$due = static function () use ($id) { q('UPDATE social_content_jobs SET next_check=? WHERE account_id=?', ['2000-01-01 00:00:00', $id]); };
check(social_content_step($account), 'First content job did not start');
check(!social_content_step($account) && $starts === 1, 'Duplicate provider job');
$due();
check(social_content_step($account), 'First content result not processed');
$record = static fn() => q('SELECT * FROM social_content WHERE account_id=?', [$id])->fetch();
check((int)$record()['views'] === 1500, 'First snapshot missing');

$nextViews = 1700;
$due();
social_content_step($account);
$fail = true;
$due();
social_content_step($account);
check((int)$record()['views'] === 1500, 'Failed refresh overwrote the last successful count');
check(q('SELECT run_id FROM social_content_jobs WHERE account_id=?', [$id])->fetchColumn() === 'content_fixture', 'Transient collection error discarded the paid run');
$fail = false;
$due();
social_content_step($account);
check($starts === 2 && (int)$record()['views'] === 1700 && (int)$record()['likes'] === 24, 'Retry did not update the post while preserving a previously reported count');
check($record()['thumbnail_url'] === $fixtures['youtube']['thumbnailUrl'], 'Refresh discarded a saved thumbnail');
check((int)q('SELECT COUNT(*) FROM social_content WHERE account_id=?', [$id])->fetchColumn() === 1, 'Refresh duplicated the post');

ob_start();
social_content_panel($account, social_content_filters(['sort'=>'views','q'=>'market']));
$html = ob_get_clean();
check(str_contains($html,'Weekly market recap') && str_contains($html,'1,700') && str_contains($html,'Approx.'), 'Published content table lacks metrics or approximate date label');
echo "Published content: four platform mappings, account isolation, dates, bounded sync, retries, deduplication, and filtered rendering passed.\n";

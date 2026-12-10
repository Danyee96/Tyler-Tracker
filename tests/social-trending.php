<?php
require __DIR__ . '/custom-plans.php';
require __DIR__ . '/../inc/personal-accounts.php';
require __DIR__ . '/../inc/personal-trending.php';

$owner = personal_accounts_owner();
$accounts = personal_accounts_by_profile(social_accounts($owner));
$today = new DateTimeImmutable('2026-12-10');
$record = static function (int $id, string $content, int $views, string $checked, string $published = '2026-12-01 12:00:00'): void {
    social_content_save($id, [[
        'external_id'=>$content, 'kind'=>'Video', 'caption'=>$content, 'url'=>'https://www.youtube.com/watch?v=StockClip01',
        'published_at'=>$published, 'date_precision'=>'time', 'views'=>$views, 'likes'=>1, 'comments'=>0, 'shares'=>null, 'saves'=>null,
    ]], $checked . ' 18:00:00');
};
$youtube = (int)$accounts['youtube']['tylerhillstocks']['id'];
$tiktok = (int)$accounts['tiktok']['tyler_hill28']['id'];
$x = (int)$accounts['x']['tylerhill']['id'];
$record($youtube, 'YouTube clip', 900, '2026-12-03');
$record($youtube, 'YouTube clip', 1100, '2026-12-09');
$record($youtube, 'YouTube clip', 1200, '2026-12-10');
$record($tiktok, 'TikTok clip', 100, '2026-12-03');
$record($tiktok, 'TikTok clip', 800, '2026-12-09');
$record($tiktok, 'TikTok clip', 810, '2026-12-10');
$record($x, 'Fresh X post', 2000, '2026-12-10', '2026-12-10 12:00:00');
$record($x, 'Adjusted X post', 100, '2026-12-09');
$record($x, 'Adjusted X post', 80, '2026-12-10');
q("INSERT INTO social_accounts (creator_id, platform, handle, profile_url, created_at) VALUES (1,'x','legacy','https://x.com/legacy',?)", [now()]);
$legacy = (int)db()->lastInsertId();
$record($legacy, 'Legacy post', 5000, '2026-12-10');

$ranked = static fn(string $period, ?DateTimeImmutable $date = null) => personal_trending_rankings($owner, $period, $date ?? $today);
check(array_column($ranked('day')['items'],'caption') === ['YouTube clip','TikTok clip'], 'Daily ranking must use observed growth across platforms');
check(array_column($ranked('week')['items'],'caption') === ['TikTok clip','YouTube clip'], 'Weekly ranking must use observed growth across platforms');
check(array_column($ranked('overall')['items'],'caption') === ['Fresh X post','YouTube clip','TikTok clip','Adjusted X post'], 'All-time rank must use total views and exclude legacy accounts');

$record($x, 'Tomorrow', 2200, '2026-12-11', '2026-12-11 12:00:00');
$fallback = $ranked('day', $today->modify('+1 day'));
check($fallback['recent'] && array_column($fallback['items'],'caption') === ['Tomorrow'], 'Recent upload fallback must remain separate from measured growth');
$record($youtube, 'YouTube clip', 1250, '2026-12-10');
check((int)$ranked('day')['items'][0]['view_growth'] === 150, 'Same-day refresh must update the daily snapshot');

echo "Trending: scoped cross-platform rankings, daily and weekly growth, all-time totals, same-day refresh, and clearly separated fallback passed.\n";

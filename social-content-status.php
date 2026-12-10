<?php
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/social-content-layout.php';
if (!personal_accounts_mode()) json_out(['ok'=>false], 404);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(['ok'=>false], 405);
$user = current_user();
if (!$user) json_out(['ok'=>false], 401);
if (!is_staff($user) || !csrf_ok($_SERVER['HTTP_X_CSRF'] ?? null)) json_out(['ok'=>false], 403);

if (($_POST['trending'] ?? '') === '1') {
    require __DIR__ . '/inc/personal-trending.php';
    session_write_close();
    $owner = personal_accounts_owner();
    $processed = social_content_tick($owner, 2);
    ob_start();
    personal_trending_render($owner, personal_trending_period($_POST['period'] ?? null), $_POST['post'] ?? null);
    json_out(['ok'=>true, 'html'=>ob_get_clean(), 'pending'=>$processed > 0]);
}

$id = filter_var($_POST['account_id'] ?? null, FILTER_VALIDATE_INT);
$account = q("SELECT * FROM social_accounts WHERE id=? AND creator_id=? AND sync_status<>'archived'", [$id, personal_accounts_owner()])->fetch();
if (!$account || !isset(PERSONAL_PROFILES[$account['platform']][$account['handle']])) json_out(['ok'=>false], 404);

// Avoid holding the user's PHP session lock while the provider responds.
session_write_close();
social_content_step($account);
$pending = (bool)q('SELECT run_id FROM social_content_jobs WHERE account_id=? AND last_error IS NULL', [$id])->fetchColumn();
ob_start();
social_content_panel($account, social_content_filters($_POST));
json_out(['ok'=>true, 'html'=>ob_get_clean(), 'pending'=>$pending]);

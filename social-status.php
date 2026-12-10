<?php
require __DIR__ . '/inc/bootstrap.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(['ok'=>false], 405);
$u = current_user();
if (!$u) json_out(['ok'=>false], 401);
if (!csrf_ok($_SERVER['HTTP_X_CSRF'] ?? null)) json_out(['ok'=>false], 419);
$cid = (int)($_POST['cid'] ?? 0);
if (!can_manage_social($u, $cid)) json_out(['ok'=>false], 403);
$personal = personal_accounts_mode();
if ($personal && (!is_staff($u) || $cid !== personal_accounts_owner())) json_out(['ok'=>false, 'error'=>'No access.'], 403);
// Due jobs start only on explicit authenticated page sync requests.
social_process_creator($cid, ($_POST['sync_due']??'')==='1');
$history = $personal && ($_POST['history'] ?? '') === '1';
$manage=($_POST['manage']??'1')==='1';
$accounts = social_accounts($cid);
$overview = $personal && ($_POST['overview'] ?? '') === '1';
$items = [];
foreach ($accounts as $account) {
    $html = '';
    if (!$overview) {
        ob_start();
        social_card($account, $personal ? false : $manage, $personal, $history);
        $html = ob_get_clean();
    }
    $items[] = ['id'=>(int)$account['id'], 'pending'=>social_enabled() && social_needs_work($account), 'html'=>$html];
}
if ($overview) {
    require __DIR__ . '/inc/personal-overview.php';
    ob_start();
    personal_overview(personal_accounts_by_profile($accounts));
    json_out(['ok'=>true, 'enabled'=>social_enabled(), 'accounts'=>$items, 'overview'=>ob_get_clean()]);
}
json_out(['ok'=>true, 'enabled'=>social_enabled(), 'accounts'=>$items, 'socials'=>social_dashboard_data($cid)]);

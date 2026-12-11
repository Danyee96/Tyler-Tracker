<?php
/**
 * Serves a creator's uploaded file to signed-in team members who are allowed
 * to see the question it was uploaded to (same rule as the profile page).
 */
require dirname(__DIR__) . '/includes/bootstrap.php';

require_login();
$c = find_visible_creator((int)($_GET['id'] ?? 0));
$index = (int)($_GET['i'] ?? -1);
$file = null;
$group = null;
foreach ($c ? creator_answers($c) : [] as $a) {
    foreach ($a['files'] as $f) {
        if ($f['index'] === $index) {
            $file = $f;
            $group = $a['group'];
        }
    }
}
if ($file && !can_see_group($group)) {
    http_response_code(403);
    exit('No access.');
}
$path = $file ? realpath(onboarding_file($file['path'])) : false;
$root = realpath(ONBOARDING_STORAGE . '/uploads');

if (!$path || !$root || !str_starts_with($path, $root . DIRECTORY_SEPARATOR) || !is_file($path)) {
    http_response_code(404);
    exit('File not found.');
}

header('Content-Type: ' . $file['mime']);
header('Content-Length: ' . filesize($path));
$disposition = str_starts_with($file['mime'], 'image/') ? 'inline' : 'attachment';
header("Content-Disposition: $disposition; filename*=UTF-8''" . rawurlencode($file['name']));
header('Cache-Control: no-store');
readfile($path);

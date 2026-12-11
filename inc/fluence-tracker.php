<?php
defined('FL') or exit;

const FLUENCE_TRACKER_URL = 'https://fluencecore.com/';
const FLUENCE_SECTIONS = [
    'overview'=>['Overview','grid','dashboard.php'],
    'activity'=>['Recent Activity','pulse','dashboard.php'],
    'directory'=>['All Creators','users','dashboard.php'],
    'creator-overview'=>['Creator Overview','user','creator.php'],
    'monthly'=>['Monthly Tracker','calendar','creator.php'],
    'goals'=>['Goals & Roadmap','target','creator.php'],
    'meetings'=>['Meetings','calendar','creator.php'],
    'feedback'=>['Feedback','chat','creator.php'],
    'social'=>['Social Channels','trend','social.php'],
    'users'=>['Users & Logins','key','users.php'],
    'tools'=>['Workspace Tools','settings','account.php'],
];
const FLUENCE_NAV = [
    ['Dashboard','grid',['overview'=>'Overview','activity'=>'Recent Activity']],
    ['Creators','users',['directory'=>'All Creators','creator-overview'=>'Creator Overview','monthly'=>'Monthly Tracker','goals'=>'Goals & Roadmap']],
    ['Creator activity','pulse',['meetings'=>'Meetings','feedback'=>'Feedback','social'=>'Social Channels']],
    ['Workspace','settings',['users'=>'Users & Logins','tools'=>'Workspace Tools']],
];
const FLUENCE_CREATOR_SECTIONS = ['creator-overview','monthly','goals','meetings','feedback','social'];

function fluence_href(string $section, array $params = []): string
{
    return 'fluence-tracker.php?' . http_build_query(['section'=>$section] + $params);
}

function fluence_config(): array
{
    global $CONFIG;
    return is_array($CONFIG['fluence_tracker'] ?? null) ? $CONFIG['fluence_tracker'] : [];
}

function fluence_has_access(array $user): bool
{
    $email = fluence_config()['viewer_email'] ?? '';
    return is_staff($user) && is_string($email) && $email !== '' && strcasecmp($user['email'], $email) === 0;
}

function fluence_fetch(string $section, array $params, array $viewer): array
{
    if (!fluence_has_access($viewer)) throw new RuntimeException('This module is restricted to the configured viewer.');
    $config = fluence_config();
    $token = $config['token'] ?? '';
    if (!is_string($token) || !preg_match('/\A[a-f0-9]{64}\z/', $token)) {
        throw new RuntimeException('The Fluence Tracker connection is not configured on this server.');
    }
    $endpoint = FLUENCE_TRACKER_URL . 'master-bridge.php';
    $local = $config['local_url'] ?? '';
    if (is_string($local) && preg_match('~\Ahttp://127\.0\.0\.1:[0-9]{1,5}/master-bridge\.php\z~', $local)) $endpoint = $local;
    $query = http_build_query(['section'=>$section] + $params);
    $key = hash('sha256', $endpoint . '?' . $query . ':' . $viewer['id'] . ':' . $token);
    $cached = $_SESSION['fluence_tracker_cache'] ?? null;
    if (is_array($cached) && ($cached['key'] ?? '') === $key && ($cached['until'] ?? 0) >= time()) return $cached['payload'];

    [$ok, $status, $decoded] = master_bridge_response($endpoint, $query, 'X-Fluence-Bridge-Token', $token);
    if ($status === 401 || $status === 403) throw new RuntimeException('Fluence Tracker denied access. Check the connection credential and the configured viewer’s permissions.');
    if ($status === 404) throw new RuntimeException('Fluence Tracker could not find this view or creator.');
    if (!$ok || $status !== 200) throw new RuntimeException('Fluence Tracker did not return data. Check that the bridge is deployed and enabled.');
    $payload = $decoded['data'] ?? null;
    if (($decoded['ok'] ?? false) !== true || !is_array($payload) || ($payload['section'] ?? '') !== $section || !is_array($payload['data'] ?? null)) {
        throw new RuntimeException('Fluence Tracker returned an unexpected response.');
    }
    $_SESSION['fluence_tracker_cache'] = ['key'=>$key, 'until'=>time()+45, 'payload'=>$payload];
    return $payload;
}

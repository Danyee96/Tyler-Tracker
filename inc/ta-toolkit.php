<?php
defined('FL') or exit;

const TA_TOOLKIT_URL = 'https://dashboard.thetatoolkit.com/';
const TA_TOOLKIT_SECTIONS = [
    'company'=>['Company Overview','grid','company'],
    'social-overview'=>['Social Overview','grid','socials'],
    'publishing'=>['Publishing','calendar','tracking'],
    'published'=>['Published Feed','list','tracking'],
    'audience'=>['Audience','users','audience'],
    'reports'=>['Reports','trend','reports'],
    'customers'=>['Customers','target','customers'],
    'creators'=>['Creator Overview','users','creator-overview'],
    'creator-tracking'=>['Creator Tracking','list','creator-tracking'],
    'team'=>['Team & Roles','users','team'],
    'platforms'=>['Platforms & Templates','layers','platforms'],
    'activity'=>['Activity','pulse','activity'],
    'tools'=>['Workspace Tools','settings','profile'],
];

const TA_TOOLKIT_NAV = [
    'company',
    'customers',
    ['Socials', 'trend', ['social-overview'=>'Overview', 'publishing'=>'Tracking', 'published'=>'Published Feed', 'audience'=>'Audience', 'reports'=>'Reports']],
    ['Creators', 'users', ['creators'=>'Overview', 'creator-tracking'=>'Tracking']],
    'activity',
    ['Workspace', 'settings', ['team'=>'Team & Roles', 'platforms'=>'Platforms & Templates', 'tools'=>'Workspace Tools']],
];

function ta_toolkit_nav_link(string $section, string $active, ?string $label = null): void
{
    [$default, $glyph] = TA_TOOLKIT_SECTIONS[$section];
    $current = $active === 'toolkit-' . $section;
    ?><a href="<?= e(ta_toolkit_href($section)) ?>" <?= $current ? 'class="on" aria-current="page"' : '' ?>><?= icon($glyph) ?><span><?= e($label ?? $default) ?></span></a><?php
}

function ta_toolkit_section(mixed $section): string
{
    return is_string($section) && isset(TA_TOOLKIT_SECTIONS[$section]) ? $section : 'company';
}

function ta_toolkit_href(string $section, array $params = []): string
{
    return 'ta-toolkit.php?' . http_build_query(['section'=>$section] + $params);
}

function ta_toolkit_original(string $page): string
{
    return TA_TOOLKIT_URL . '#/' . rawurlencode($page);
}

function ta_toolkit_config(): array
{
    global $CONFIG;
    return is_array($CONFIG['ta_toolkit'] ?? null) ? $CONFIG['ta_toolkit'] : [];
}

function ta_toolkit_has_access(array $user): bool
{
    $email = ta_toolkit_config()['viewer_email'] ?? '';
    return is_staff($user) && is_string($email) && $email !== '' && strcasecmp($user['email'], $email) === 0;
}

function ta_toolkit_fetch(string $section, array $params, array $viewer): array
{
    if (!ta_toolkit_has_access($viewer)) throw new RuntimeException('This module is restricted to the configured Master Dashboard account.');
    $config = ta_toolkit_config();
    $token = $config['token'] ?? '';
    if (!is_string($token) || !preg_match('/\A[a-f0-9]{64}\z/', $token)) {
        throw new RuntimeException('The TA Toolkit connection is not configured on this server.');
    }
    $endpoint = TA_TOOLKIT_URL . 'api.php';
    $local = $config['local_url'] ?? '';
    if (is_string($local) && preg_match('~\Ahttp://127\.0\.0\.1:[0-9]{1,5}/api\.php\z~', $local)) $endpoint = $local;
    $query = http_build_query(['r'=>'master.read','section'=>$section] + $params);
    $cacheKey = hash('sha256', $endpoint . '?' . $query . ':' . $viewer['id'] . ':' . $token);
    $cached = $_SESSION['ta_toolkit_cache'] ?? null;
    if (is_array($cached) && ($cached['key'] ?? '') === $cacheKey && ($cached['until'] ?? 0) >= time()) return $cached['payload'];
    if (!function_exists('curl_init')) throw new RuntimeException('PHP cURL is required for the TA Toolkit connection.');

    $body = '';
    $request = curl_init($endpoint . '?' . $query);
    curl_setopt_array($request, [
        CURLOPT_CONNECTTIMEOUT=>3, CURLOPT_TIMEOUT=>8, CURLOPT_FOLLOWLOCATION=>false,
        CURLOPT_PROTOCOLS=>str_starts_with($endpoint, 'https:') ? CURLPROTO_HTTPS : CURLPROTO_HTTP,
        CURLOPT_HTTPHEADER=>['Accept: application/json', 'X-TA-Bridge-Token: ' . $token],
        CURLOPT_WRITEFUNCTION=>static function ($handle, string $chunk) use (&$body): int {
            if (strlen($body) + strlen($chunk) > 2_000_000) return 0;
            $body .= $chunk;
            return strlen($chunk);
        },
    ]);
    $ok = curl_exec($request);
    $status = curl_getinfo($request, CURLINFO_HTTP_CODE);
    curl_close($request);
    if ($status === 401 || $status === 403) throw new RuntimeException('TA Toolkit denied access to this section. Check the connection credential and Tyler’s Toolkit permissions.');
    if (!$ok || $status !== 200) throw new RuntimeException('TA Toolkit could not return data. Check that the bridge is deployed and enabled.');
    $decoded = json_decode($body, true);
    $payload = $decoded['data'] ?? null;
    if (($decoded['ok'] ?? false) !== true || !is_array($payload) || ($payload['section'] ?? '') !== $section || !is_array($payload['data'] ?? null)) {
        throw new RuntimeException('TA Toolkit returned an unexpected response.');
    }
    $_SESSION['ta_toolkit_cache'] = ['key'=>$cacheKey, 'until'=>time()+45, 'payload'=>$payload];
    return $payload;
}

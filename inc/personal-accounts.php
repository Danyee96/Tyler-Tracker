<?php
defined('FL') or exit;

const PERSONAL_ACCOUNT_OWNER = 'personal-accounts@tylerhill.invalid';
const PERSONAL_PROFILES = [
    'youtube' => [
        'tylerhillstocks' => 'Tyler Hill Stocks',
        'tylerhillcryptoyt' => 'Tyler Hill Crypto',
        'tylerhillunlocked' => 'Tyler Hill Unlocked',
    ],
    'instagram' => ['tylerhillunlocked' => 'Tyler Hill Unlocked'],
    'x' => ['tylerhill' => 'Tyler Hill'],
    'tiktok' => ['tyler_hill28' => 'Tyler Hill'],
];

function personal_accounts_mode(): bool
{
    global $CONFIG;
    return (bool)($CONFIG['personal_accounts_mode'] ?? true);
}

function personal_accounts_owner(): int
{
    $findOwner = fn() => q('SELECT id, role, password_hash, is_active FROM users WHERE email=?', [PERSONAL_ACCOUNT_OWNER])->fetch();
    $owner = $findOwner();
    if (!$owner) {
        try {
            q("INSERT INTO users (name,email,password_hash,role,is_active,created_at) VALUES (?,?,?,'creator',1,?)",
                ['Tyler Hill Personal Accounts', PERSONAL_ACCOUNT_OWNER, '!', now()]);
        } catch (PDOException $e) {
            if (!$findOwner()) throw $e;
        }
        $owner = $findOwner();
    }
    if (!$owner || $owner['role'] !== 'creator' || $owner['password_hash'] !== '!' || !(int)$owner['is_active']) {
        throw new RuntimeException('Personal Accounts storage owner is unavailable.');
    }
    $id = (int)$owner['id'];
    $existing = [];
    foreach (q('SELECT platform, handle FROM social_accounts WHERE creator_id=?', [$id])->fetchAll() as $profile) {
        $existing[$profile['platform']][$profile['handle']] = true;
    }
    foreach (PERSONAL_PROFILES as $platform => $profiles) {
        foreach (array_keys($profiles) as $handle) {
            if (isset($existing[$platform][$handle])) continue;
            $identity = social_identity($platform, $handle);
            upsert('social_accounts', ['creator_id', 'platform', 'handle'], [
                'creator_id' => $id, 'platform' => $platform, 'handle' => $identity['handle'],
                'profile_url' => $identity['profile_url'], 'created_at' => now(),
            ]);
        }
    }
    return $id;
}

function personal_accounts_link(string $platform = '', string $profile = ''): string
{
    $params = array_filter(['platform' => $platform, 'profile' => $profile], fn($value) => $value !== '');
    return 'personal-accounts.php' . ($params ? '?' . http_build_query($params) : '');
}

function personal_accounts_enforce_routes(): void
{
    if (PHP_SAPI === 'cli' || !personal_accounts_mode()) return;
    $route = basename($_SERVER['SCRIPT_NAME'] ?? '');
    $public = ['index.php', 'login.php', 'logout.php', 'install.php'];
    if (in_array($route, $public, true)) return;
    $allowed = ['personal-accounts.php', 'personal-trending.php', 'ta-toolkit.php', 'account.php', 'social-setup.php', 'social-status.php', 'social-refresh.php', 'social-content-status.php'];
    if (in_array($route, $allowed, true)) return;
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && in_array($route, ['dashboard.php','creator.php','users.php','planner.php','creator-edit.php','board-edit.php','social.php','assistant.php'], true)) {
        redirect('index.php');
    }
    http_response_code(404);
    exit;
}

function personal_accounts_by_profile(array $accounts): array
{
    $profiles = [];
    foreach ($accounts as $account) {
        if (isset(PERSONAL_PROFILES[$account['platform']][$account['handle']])) {
            $profiles[$account['platform']][$account['handle']] = $account;
        }
    }
    return $profiles;
}

function personal_platform_mark(string $platform): string
{
    $logo = 'assets/platform-logos/' . rawurlencode($platform) . '.svg';
    return '<span class="personal-platform-mark mark-' . e($platform) . '" aria-hidden="true">'
        . '<img src="' . e($logo) . '" width="24" height="24" alt=""></span>';
}

<?php
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));

$workspace = require dirname(APP_ROOT) . '/config.php';
$local = dirname(APP_ROOT) . '/config.local.php';
if (is_file($local)) $workspace = array_replace_recursive($workspace, require $local);
$GLOBALS['workspace_db'] = $workspace['db'];
$settings = $workspace['creator_onboarding'] ?? [];
define('ONBOARDING_STORAGE', dirname(APP_ROOT, 2) . '/creator-onboarding-private-' . substr(hash('sha256', APP_ROOT), 0, 12));
$GLOBALS['config'] = array_replace([
    'site_name' => 'Tyler Hill',
    'timezone' => $workspace['timezone'] ?? 'UTC',
    'allow_open_onboarding' => false,
    'max_upload_mb' => 8,
    'max_upload_files' => 5,
], $settings, [
    'db' => ['driver' => 'sqlite', 'sqlite_path' => ONBOARDING_STORAGE . '/onboarding.sqlite'],
    'debug' => false,
]);
unset($workspace, $settings);

date_default_timezone_set($GLOBALS['config']['timezone'] ?? 'UTC');
error_reporting(E_ALL);
ini_set('display_errors', !empty($GLOBALS['config']['debug']) ? '1' : '0');

$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

session_name('fluence_sess');
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'secure'   => $https,
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
umask(0077);

require APP_ROOT . '/includes/workspace.php';
require APP_ROOT . '/includes/functions.php';
require APP_ROOT . '/includes/db.php';
require APP_ROOT . '/includes/forms.php';
require APP_ROOT . '/includes/social.php';
require APP_ROOT . '/includes/contracts.php';
require APP_ROOT . '/includes/icons.php';

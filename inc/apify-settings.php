<?php
defined('FL') or exit;

function apify_settings_file(): string
{
    return dirname(__DIR__) . '/config.apify.php';
}

function apify_saved_token(): string
{
    $file = apify_settings_file();
    if (!is_file($file)) return '';
    $settings = require $file;
    return is_array($settings) && is_string($settings['token'] ?? null) ? $settings['token'] : '';
}

function apify_save_token(mixed $input): void
{
    $token = is_string($input) ? trim($input) : '';
    if (!preg_match('/\A[A-Za-z0-9_.-]{16,512}\z/', $token)) {
        throw new InvalidArgumentException('Enter a valid Apify API token.');
    }

    $file = apify_settings_file();
    $directory = dirname($file);
    $temporary = @tempnam($directory, '.apify-');
    if ($temporary === false) throw new RuntimeException('The server could not open its private settings file.');
    try {
        if (dirname($temporary) !== realpath($directory) || !@chmod($temporary, 0600)) {
            throw new RuntimeException('The server could not create its private settings file.');
        }
        $contents = "<?php\nreturn " . var_export(['token'=>$token], true) . ";\n";
        if (@file_put_contents($temporary, $contents, LOCK_EX) !== strlen($contents) || !@rename($temporary, $file)) {
            throw new RuntimeException('The server could not save the token. Check the configuration directory permissions.');
        }
        if (function_exists('opcache_invalidate')) opcache_invalidate($file, true);
    } finally {
        if (is_file($temporary)) @unlink($temporary);
    }
}

function apify_test_saved_token(): void
{
    if (!social_enabled()) throw new RuntimeException('Save an Apify token first.');
    $result = apify_request('GET', '/users/me');
    if (!is_string($result['data']['id'] ?? null) || $result['data']['id'] === '') {
        throw new RuntimeException('Apify did not confirm the token.');
    }
}

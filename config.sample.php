<?php
/**
 * Tyler Hill — configuration
 * Copy this file to config.php and fill in your Hostinger MySQL details
 * (hPanel → Databases → MySQL Databases).
 */
return [
    'db' => [
        // 'mysql' on Hostinger. Use 'sqlite' for quick local testing (php -S localhost:8000).
        'driver'      => 'mysql',
        'host'        => 'localhost',
        'port'        => 3306,
        'name'        => 'u000000000_fluence',
        'user'        => 'u000000000_fluence',
        'pass'        => 'CHANGE_ME',
        'sqlite_path' => __DIR__ . '/data/fluence.sqlite',
    ],

    // Optional: keep the real token in config.local.php (Git-ignored).
    'apify' => ['token' => '', 'refresh_hours' => 24, 'max_run_cost_usd' => 0.05, 'content_max_run_cost_usd' => 0.10],

    // Optional read-only link to the live TA Toolkit. Keep the real token in config.local.php.
    'ta_toolkit' => ['token' => '', 'viewer_email' => ''],
    'fluence_tracker' => ['token' => '', 'viewer_email' => ''],

    // Super Admin account settings can store a private key and enable live access.
    'grok' => ['enabled'=>false, 'allow_remote'=>false, 'api_key'=>'', 'model'=>'grok-4.7'],

    // Open the Personal Accounts workspace. Set false to restore the client tracker.
    'personal_accounts_mode' => true,
    // Show the bundled fictional creators in local demos only.
    'creator_tracker_show_demo' => false,

    'app_name' => 'Tyler Hill Creator Tracker',
    'timezone' => 'Asia/Karachi',

    // Admins are view-only by default. Set true to let admins edit creator data too.
    'admin_can_edit' => false,
];

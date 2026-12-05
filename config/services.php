<?php

declare(strict_types=1);

return [

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
            'verbose_channel' => env('SLACK_VERBOSE_CHANNEL'),
            'admin_alerts_channel' => env('SLACK_ADMIN_ALERTS_CHANNEL'),
            'manager_alerts_channel' => env('SLACK_MANAGER_ALERTS_CHANNEL'),
        ],
    ],

    'supabase' => [
        'url' => env('SUPABASE_URL'),

        'local_bypass_secret' => env('SUPABASE_LOCAL_BYPASS_SECRET'),
        'local_test_email' => env('SUPABASE_LOCAL_TEST_EMAIL'),

        'require_mfa' => env('SUPABASE_REQUIRE_MFA', true) !== false,
    ],

    'ad_spend_sync' => [
        'enabled' => env('AD_SPEND_SYNC_ENABLED', true),
    ],

];

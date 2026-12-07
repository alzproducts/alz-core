<?php

declare(strict_types=1);

return [

    'client_id' => env('BING_ADS_CLIENT_ID'),
    'client_secret' => env('BING_ADS_CLIENT_SECRET'),
    'refresh_token' => env('BING_ADS_REFRESH_TOKEN'),

    'developer_token' => env('BING_ADS_DEVELOPER_TOKEN'),
    'account_id' => env('BING_ADS_ACCOUNT_ID'),
    'customer_id' => env('BING_ADS_CUSTOMER_ID'),

    'environment' => env('BING_ADS_ENVIRONMENT', 'Production'),

    'report_poll_interval_seconds' => (int) env('BING_ADS_REPORT_POLL_INTERVAL', 10),
    'report_poll_max_attempts' => (int) env('BING_ADS_REPORT_POLL_MAX_ATTEMPTS', 30),

    // Microsoft restates recent days; the nightly product spend sync re-pulls this many trailing days (a weekly sync re-pulls 30).
    'product_spend_refresh_days' => (int) env('BING_ADS_PRODUCT_SPEND_REFRESH_DAYS', 10),

    'offline_lead_conversion_goal_name' => env('BING_ADS_OFFLINE_LEAD_CONVERSION_GOAL_NAME'),
];

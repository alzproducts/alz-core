<?php

declare(strict_types=1);

return [
    'base_url' => env('MIXPANEL_BASE_URL', 'https://api-eu.mixpanel.com'),
    'export_api_base_url' => env('MIXPANEL_EXPORT_API_BASE_URL', 'https://data-eu.mixpanel.com'),
    'project_id' => env('MIXPANEL_PROJECT_ID'),

    'analytics_salt' => env('ANALYTICS_SALT'),

    'lookup_tables' => [
        'utm_campaigns' => env('MIXPANEL_LOOKUP_TABLE_UTM_CAMPAIGNS'),
        'order_enrichment' => env('MIXPANEL_LOOKUP_TABLE_ORDER_ENRICHMENT'),
        'product_enrichment' => env('MIXPANEL_LOOKUP_TABLE_PRODUCT_ENRICHMENT'),
    ],

    'service_account_username' => env('MIXPANEL_SERVICE_ACCOUNT_USERNAME'),
    'service_account_password' => env('MIXPANEL_SERVICE_ACCOUNT_PASSWORD'),

    'allow_empty_export' => env('MIXPANEL_ALLOW_EMPTY_EXPORT', false),

    'timeout' => env('MIXPANEL_TIMEOUT', 30),
    'retry_times' => env('MIXPANEL_RETRY_TIMES', 3),
    'retry_delay' => env('MIXPANEL_RETRY_DELAY', 100),

    'log_level' => env('MIXPANEL_LOG_LEVEL'),
];

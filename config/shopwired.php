<?php

declare(strict_types=1);

use Database\Seeders\ProductSlice\SeedIds;

return [

    'api_key' => env('SHOPWIRED_API_KEY'),
    'api_secret' => env('SHOPWIRED_API_SECRET'),

    'base_url' => env('SHOPWIRED_BASE_URL'),

    'log_level' => env('SHOPWIRED_LOG_LEVEL'),

    'timeout' => 30,
    'retry_times' => 3,
    'retry_delay' => 100,

    'standard_sign_product_id' => env('SHOPWIRED_STANDARD_SIGN_PRODUCT_ID'),

    'webhook_secret' => env('SHOPWIRED_WEBHOOK_SECRET'),

    'sale_category_id' => (int) env(
        'SHOPWIRED_SALE_CATEGORY_ID',
        in_array(env('APP_ENV'), ['local', 'testing'], true) ? SeedIds::SALE_CATEGORY_ID : null,
    ),

    'best_sellers_limit' => (int) env('SHOPWIRED_BEST_SELLERS_LIMIT', 48),

    'best_sellers_category_id' => (int) env('SHOPWIRED_BEST_SELLERS_CATEGORY_ID'),

    'webhook_staleness_hours' => 24,

    'excluded_customer_emails' => array_values(array_filter(
        [
            env('EMAIL_PRIMARY'),
            env('EMAIL_SECONDARY'),
        ],
        static fn(mixed $email): bool => is_string($email) && $email !== '',
    )),

    'test_product' => [
        'product_id' => (int) env('SHOPWIRED_TEST_PRODUCT_ID'),
        'sku' => (string) env('SHOPWIRED_TEST_PRODUCT_SKU'),
    ],

];

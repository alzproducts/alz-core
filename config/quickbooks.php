<?php

declare(strict_types=1);

return [

    'environment' => env('QUICKBOOKS_ENVIRONMENT'),
    'client_id' => env('QUICKBOOKS_CLIENT_ID'),
    'client_secret' => env('QUICKBOOKS_CLIENT_SECRET'),
    'redirect_uri' => env('QUICKBOOKS_REDIRECT_URI'),
    'realm_id' => env('QUICKBOOKS_REALM_ID'),

    'cache_store' => env('QUICKBOOKS_CACHE_STORE', 'redis'),

    'doc_number_prefix' => env('QBO_RUN_DOC_NUMBER_PREFIX', ''),
    'customer_name_suffix' => env('QBO_RUN_CUSTOMER_NAME_SUFFIX', ''),

    'backfill_floor_date' => env('QUICKBOOKS_BACKFILL_FLOOR_DATE'),

    'order_sync_concurrency' => env('QUICKBOOKS_ORDER_SYNC_CONCURRENCY', 1),
];

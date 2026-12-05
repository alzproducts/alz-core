<?php

declare(strict_types=1);

return [

    'doofinder' => [
        'source_url' => env('FEEDS_DOOFINDER_SOURCE_URL'),
        'storage_disk' => env('FEEDS_STORAGE_DISK', 's3'),
        'storage_path' => 'feeds/doofinder-processed.xml',
        'public_prefix' => 'doofinder',
        'public_guid' => env('DOOFINDER_FEED_GUID'),
        'signed_url_expiry_minutes' => 1440,
    ],

];

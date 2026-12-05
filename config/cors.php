<?php

declare(strict_types=1);

return [
    'paths' => ['api/contact', 'api/checkout/snapshot', 'api/display-number'],

    'allowed_methods' => ['POST', 'OPTIONS'],

    'allowed_origins' => array_filter(
        explode(',', (string) env('CORS_ALLOWED_ORIGINS', '')),
        static fn(string $origin): bool => $origin !== '',
    ),

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['Content-Type', 'Accept', 'X-Requested-With'],

    'exposed_headers' => [],

    'max_age' => 86400,

    'supports_credentials' => false,
];

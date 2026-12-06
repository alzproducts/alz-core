<?php

declare(strict_types=1);

return [
    'api_key'     => env('REVIEWSIO_API_KEY'),
    'store_id'    => env('REVIEWSIO_STORE'),

    'timeout'     => 30,
    'retry_times' => 3,
    'retry_delay' => 100,

    'enabled'     => env('REVIEWSIO_ENABLED', true),
];

<?php

declare(strict_types=1);

return [

    'application_id' => env('LINNWORKS_APPLICATION_ID'),
    'application_secret' => env('LINNWORKS_APPLICATION_SECRET'),
    'installation_token' => env('LINNWORKS_INSTALLATION_TOKEN'),

    'auth_url' => env('LINNWORKS_AUTH_URL', ''),

    'timeout' => 30,
    'cache_ttl_buffer' => 300,

    'log_level' => env('LINNWORKS_LOG_LEVEL'),

];

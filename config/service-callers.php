<?php

declare(strict_types=1);

return [

    'alz_connect' => [
        'token_sha256' => env('ALZ_CONNECT_BEARER_SHA256'),
        'allowed_ips' => env('ALZ_CONNECT_ALLOWED_IPS'),
    ],
];

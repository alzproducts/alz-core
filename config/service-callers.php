<?php

declare(strict_types=1);

return [

    'alz_connect' => [
        'token_sha256' => env('ALZ_CONNECT_BEARER_SHA256'),
        'allowed_ips' => env('ALZ_CONNECT_ALLOWED_IPS'),
    ],

    // Cloud agent sessions egress through a shared proxy with no fixed IP, so this caller is token-only.
    'agent_reports' => [
        'token_sha256' => env('AGENT_REPORTS_BEARER_SHA256'),
        'allow_any_ip' => true,
    ],
];

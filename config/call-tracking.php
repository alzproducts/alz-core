<?php

declare(strict_types=1);

return [

    'attribution_window_hours' => (int) env('CALL_TRACKING_ATTRIBUTION_WINDOW_HOURS', 6),

    'default_business_phone_number' => env('DEFAULT_BUSINESS_PHONE_NUMBER'),

    /*
    |--------------------------------------------------------------------------
    | Twilio Credentials
    |--------------------------------------------------------------------------
    |
    | Account auth token for the Twilio account that hosts the tracking-number
    | pool. Also signs inbound webhooks — Twilio's RequestValidator hashes the
    | request URL + params with this token (no separate webhook signing secret,
    | unlike Stripe).
    |
    */

    'twilio_auth_token' => env('TWILIO_AUTH_TOKEN'),
];

<?php

declare(strict_types=1);

return [

    'mailboxes' => [
        'support' => (int) env('HELPSCOUT_MAILBOX_SUPPORT'),
        'purchase_orders' => (int) env('HELPSCOUT_MAILBOX_PURCHASE_ORDERS'),
        'suppliers_purchasing' => (int) env('HELPSCOUT_MAILBOX_SUPPLIERS_PURCHASING'),
        'accounts' => (int) env('HELPSCOUT_MAILBOX_ACCOUNTS'),
    ],

    'timeout_seconds' => 30,
    'retry_attempts' => 3,

    'negative_reviews_tag' => 'negative-review',

    'system_user_id' => (int) env('HELPSCOUT_SYSTEM_USER_ID', 0),

    'email_aliases' => (static function (): array {
        $from = (string) env('EMAIL_SECONDARY', '');
        $to = (string) env('EMAIL_PRIMARY', '');

        return $from !== '' && $to !== '' ? [$from => $to] : [];
    })(),

    'auth' => [
        'type' => env('HELPSCOUT_AUTH_TYPE'),

        'appId' => env('HELPSCOUT_APP_ID', ''),

        'appSecret' => env('HELPSCOUT_APP_SECRET', ''),

        'clientId' => env('HELPSCOUT_CLIENT_ID', ''),

        'apiKey' => env('HELPSCOUT_API_KEY', ''),
    ],

];

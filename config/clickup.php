<?php

declare(strict_types=1);

return [
    // Blank means the production API. The verify stack points it at its ClickUp vendor fake.
    'base_url' => env('CLICKUP_BASE_URL', ''),

    'list_ids' => [
        'alz_products_team_tasks' => env('CLICKUP_LIST_ID_ALZ_PRODUCTS_TEAM_TASKS'),
    ],

    'complete_status' => env('CLICKUP_COMPLETE_STATUS', 'CLOSED'),

    'timeout_seconds' => 15,
];

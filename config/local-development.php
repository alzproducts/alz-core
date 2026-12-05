<?php

declare(strict_types=1);

return [

    'test_user_personas' => [
        'dev@alzadmin.test' => [
            'email' => env('EMAIL_PRIMARY'),
            'user_id' => '00000000-0000-0000-0000-000000000001',
            'is_approved' => true,
            'role_name' => 'admin',
            'departments' => null,
        ],
        'default-guest@alzadmin.test' => [
            'email' => env('EMAIL_PRIMARY'),
            'user_id' => '00000000-0000-0000-0000-000000000002',
            'is_approved' => true,
            'role_name' => 'guest',
            'departments' => null,
        ],
    ],

    'seed' => [
        'faker_seed' => env('SEED_FAKER_SEED'),
        'fresh' => false,
        'dry_run' => false,
    ],

];

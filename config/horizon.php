<?php

declare(strict_types=1);

use App\Presentation\Http\Middleware\HorizonBasicAuthMiddleware;
use Illuminate\Support\Str;

return [

    'domain' => env('HORIZON_DOMAIN'),

    'auth' => [
        'username' => env('HORIZON_USER'),
        'password' => env('HORIZON_PASSWORD'),
    ],

    'path' => env('HORIZON_PATH', 'horizon'),

    'use' => 'default',

    'prefix' => env(
        'HORIZON_PREFIX',
        Str::slug((string) env('APP_NAME', 'laravel'), '_') . '_horizon:',
    ),

    'middleware' => ['web', 'throttle:horizon-auth', HorizonBasicAuthMiddleware::class],

    'waits' => [
        'redis:high' => 30,
        'redis:default' => 60,
        'redis-long:low' => 120,
        'redis:bulk' => 120,
        // intentional: the monthly order sync queues every month at once; a month job expires unrun after 24 hours
        'redis-xl:background' => 24 * 60 * 60,
    ],

    'trim' => [
        'recent' => 1440,
        'pending' => 1440,
        'completed' => 1440,
        'recent_failed' => 10080,
        'failed' => 10080,
        'monitored' => 10080,
    ],

    'silenced' => [
    ],

    'silenced_tags' => [
    ],

    'metrics' => [
        'trim_snapshots' => [
            'job' => 24,
            'queue' => 2016,
        ],
    ],

    'fast_termination' => true,

    'memory_limit' => 256,

    /*
    |--------------------------------------------------------------------------
    | File Watching
    |--------------------------------------------------------------------------
    |
    | Paths horizon:listen restarts Horizon on. intentional: .env is left out
    | because a restart cannot re-read it.
    |
    */

    'watch' => [
        'app',
        'bootstrap/app.php',
        'bootstrap/providers.php',
        'config',
        'database',
        'routes',
        'composer.lock',
    ],

    'defaults' => [
        'supervisor-1' => [
            'connection' => 'redis',
            'queue' => ['high', 'default'],
            'balance' => 'auto',
            'autoScalingStrategy' => 'time',
            'maxProcesses' => 1,
            'maxTime' => 3600,
            'maxJobs' => 500,
            'memory' => 512,
            'tries' => 1,
            'timeout' => 60,
            'nice' => 0,
        ],
        'supervisor-low' => [
            'connection' => 'redis-long',
            'queue' => ['low'],
            'balance' => 'auto',
            'autoScalingStrategy' => 'time',
            'maxProcesses' => 1,
            'maxTime' => 3600,
            'maxJobs' => 500,
            'memory' => 512,
            'tries' => 1,
            'timeout' => 9300,
            'nice' => 0,
        ],
        'supervisor-bulk' => [
            'connection' => 'redis',
            'queue' => ['bulk'],
            'balance' => 'auto',
            'autoScalingStrategy' => 'time',
            'maxProcesses' => 1,
            'maxTime' => 3600,
            'maxJobs' => 1000,
            'memory' => 512,
            'tries' => 1,
            'timeout' => 60,
            'nice' => 0,
        ],
        'supervisor-background' => [
            'connection' => 'redis-xl',
            'queue' => ['background'],
            'balance' => 'auto',
            'autoScalingStrategy' => 'time',
            'maxProcesses' => 1,
            'maxTime' => 50400,
            'maxJobs' => 50,
            'memory' => 512,
            'tries' => 1,
            'timeout' => 43500,
            'nice' => 0,
        ],
    ],

    'environments' => [
        'production' => [
            'supervisor-1' => [
                'maxProcesses' => 8,
                'balanceMaxShift' => 1,
                'balanceCooldown' => 3,
                'tries' => 3,
                'timeout' => 90,
                'maxTime' => 3600,
                'maxJobs' => 100,
            ],
            'supervisor-low' => [
                'minProcesses' => 1,
                'maxProcesses' => 6,
                'tries' => 3,
                'timeout' => 9300,
                'maxTime' => 10800,
                'nice' => 10,
            ],
            'supervisor-background' => [
                'minProcesses' => 1,
                'maxProcesses' => 2,
                'timeout' => 43500,
                'maxTime' => 50400,
                'nice' => 10,
            ],
            'supervisor-bulk' => [
                'minProcesses' => 1,
                'maxProcesses' => 3,
                'tries' => 3,
                'timeout' => 90,
                'nice' => 10,
            ],
        ],

        'local' => [
            'supervisor-1' => [
                'maxProcesses' => 3,
            ],
            'supervisor-low' => [
                'maxProcesses' => 1,
            ],
            'supervisor-bulk' => [
                'maxProcesses' => 1,
            ],
            'supervisor-background' => [
                'maxProcesses' => 1,
            ],
        ],
    ],
];

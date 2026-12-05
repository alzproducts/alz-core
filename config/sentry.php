<?php

declare(strict_types=1);
use Illuminate\Auth\AuthenticationException;

return [
    'dsn' => env('SENTRY_LARAVEL_DSN'),

    'environment' => env('SENTRY_ENVIRONMENT', env('APP_ENV', 'production')),

    'release' => env('SENTRY_RELEASE'),

    'sample_rate' => env('SENTRY_SAMPLE_RATE') === null ? 1.0 : (float) env('SENTRY_SAMPLE_RATE'),

    'traces_sample_rate' => (float) env('SENTRY_TRACES_SAMPLE_RATE', 0.1),

    'profiles_sample_rate' => (float) env('SENTRY_PROFILES_SAMPLE_RATE', 0.1),

    'send_default_pii' => false,

    'ignore_exceptions' => [
        AuthenticationException::class,
    ],

    'ignore_transactions' => [
        '/up',
    ],

    // NOTE: before_send is set via AppServiceProvider, not here
    // (class name strings aren't callable by Sentry SDK)

    'breadcrumbs' => [
        'logs' => true,

        'cache' => true,

        'livewire' => false,

        'sql_queries' => true,

        'sql_bindings' => false,

        'queue_info' => true,

        'command_info' => true,

        'http_client_requests' => true,

        'notifications' => true,
    ],

    'tracing' => [
        'queue_job_transactions' => env('SENTRY_TRACE_QUEUE_ENABLED', true),

        'queue_jobs' => env('SENTRY_TRACE_QUEUE_JOBS_ENABLED', true),

        'sql_queries' => env('SENTRY_TRACE_SQL_QUERIES_ENABLED', true),

        'sql_bindings' => env('SENTRY_TRACE_SQL_BINDINGS_ENABLED', false),

        'sql_origin' => env('SENTRY_TRACE_SQL_ORIGIN_ENABLED', true),

        'sql_origin_threshold_ms' => env('SENTRY_TRACE_SQL_ORIGIN_THRESHOLD_MS', 100),

        'views' => env('SENTRY_TRACE_VIEWS_ENABLED', true),

        'livewire' => env('SENTRY_TRACE_LIVEWIRE_ENABLED', false),

        'http_client_requests' => env('SENTRY_TRACE_HTTP_CLIENT_REQUESTS_ENABLED', true),

        'cache' => env('SENTRY_TRACE_CACHE_ENABLED', true),

        'redis_commands' => env('SENTRY_TRACE_REDIS_COMMANDS', false),

        'redis_origin' => env('SENTRY_TRACE_REDIS_ORIGIN_ENABLED', true),

        'notifications' => env('SENTRY_TRACE_NOTIFICATIONS_ENABLED', true),

        'missing_routes' => env('SENTRY_TRACE_MISSING_ROUTES_ENABLED', false),

        'continue_after_response' => env('SENTRY_TRACE_CONTINUE_AFTER_RESPONSE', true),

        'default_integrations' => env('SENTRY_TRACE_DEFAULT_INTEGRATIONS_ENABLED', true),
    ],

    'controllers_base_namespace' => 'App\\Presentation\\Http\\Controllers',
];

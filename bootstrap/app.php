<?php

declare(strict_types=1);

use App\Domain\Catalog\CustomFields\Exceptions\AdminOnlyCustomFieldWriteException;
use App\Domain\Exceptions\ValidationFailedException;
use App\Presentation\Http\Api\AdminOnlyCustomFieldWriteExceptionMapper;
use App\Presentation\Http\Api\InternalApiExceptionMapper;
use App\Presentation\Http\Api\Middleware\ForceJsonResponseMiddleware;
use App\Presentation\Http\Api\RateLimitExceededExceptionMapper;
use App\Presentation\Http\Auth\Middleware\ValidateSupabaseJwtMiddleware;
use App\Presentation\Http\Middleware\EnsureUserApprovedMiddleware;
use App\Presentation\Http\Middleware\SetCloudflareClientIpMiddleware;
use App\Presentation\Http\Middleware\SetRequestContextMiddleware;
use App\Presentation\Http\Middleware\SetRlsContextMiddleware;
use App\Presentation\Http\QuickBooks\QuickBooksCallbackExceptionMapper;
use App\Presentation\Http\QuickBooks\QuickBooksOrderSyncExceptionMapper;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Sentry\Laravel\Integration;

return Application::configure(basePath: dirname(__DIR__))
    ->withCommands([
        __DIR__ . '/../app/Presentation/Console/Commands',
    ])
    ->withRouting(
        api: __DIR__ . '/../routes/api.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
        then: static function (Application $app): void {
            // Router comes from the container, not the Route facade: facade calls inside a
            // closure resolve through Facade::__callStatic, whose @throws RuntimeException
            // trips shipmonk.checkedExceptionInCallable.
            $app['router']->group(['middleware' => [SubstituteBindings::class]], __DIR__ . '/../routes/web.php');
        },
    )
    ->withMiddleware(static function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');

        $middleware->prepend([SetCloudflareClientIpMiddleware::class, ForceJsonResponseMiddleware::class]);

        $middleware->append(SetRequestContextMiddleware::class);

        $middleware->appendToGroup('auth.supabase', [
            ValidateSupabaseJwtMiddleware::class,
            EnsureUserApprovedMiddleware::class,
            SetRlsContextMiddleware::class,
        ]);
    })
    ->withExceptions(static function (Exceptions $exceptions): void {
        if (config('app.sentry_report_validation_failures') !== true) {
            $exceptions->dontReport(ValidationFailedException::class);
        }

        // An expected 403: AdminOnlyCustomFieldWriteExceptionMapper writes its security-channel event.
        $exceptions->dontReport(AdminOnlyCustomFieldWriteException::class);

        Integration::handles($exceptions);

        $exceptions->render(RateLimitExceededExceptionMapper::logThenRenderDefault(...));
        $exceptions->render(AdminOnlyCustomFieldWriteExceptionMapper::logThenRenderDefault(...));

        $exceptions->render(QuickBooksCallbackExceptionMapper::render(...));
        $exceptions->render(QuickBooksOrderSyncExceptionMapper::render(...));

        $exceptions->render(InternalApiExceptionMapper::render(...));
    })->create();

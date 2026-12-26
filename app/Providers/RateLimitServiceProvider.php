<?php

declare(strict_types=1);

namespace App\Providers;

use App\Application\Catalog\UseCases\ImportMissingMastersUseCase;
use App\Domain\Access\ValueObjects\AuthenticatedUser;
use App\Infrastructure\Jobs\Middleware\ServiceRateLimiter;
use App\Presentation\Http\Middleware\AuthenticateServiceCallerMiddleware;
use App\Presentation\Http\Middleware\ThrottleServiceCallerMiddleware;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use LogicException;
use Override;
use Symfony\Component\HttpFoundation\Response;

final class RateLimitServiceProvider extends ServiceProvider
{
    public const int API_PER_MINUTE = 60;

    /** Sized so one server-side egress IP carrying every staff member's traffic stays under it. */
    public const int GLOBAL_PER_MINUTE = 600;

    /** Failed Basic Auth attempts one IP may make per minute on Horizon and ops/queue-health; successful requests do not count. */
    public const int HORIZON_AUTH_FAILURES_PER_MINUTE = 5;

    #[Override]
    public function register(): void {}

    public function boot(): void
    {
        $this->registerHttpLimiters();
        $this->registerQueueLimiters();
    }

    private function registerHttpLimiters(): void
    {
        $isLocal = \app()->environment('local');

        $this->registerApiLimiter($isLocal);
        $this->registerServiceCallerLimiter($isLocal);

        RateLimiter::for('webhooks', static fn(Request $request): Limit => $isLocal ? Limit::none() : Limit::perMinute(300)->by($request->ip()));
        RateLimiter::for('global', static fn(Request $request): Limit => $isLocal ? Limit::none() : Limit::perMinute(self::GLOBAL_PER_MINUTE)->by($request->ip()));
        RateLimiter::for('public-default', static fn(Request $request): Limit => $isLocal ? Limit::none() : Limit::perMinute(5)->by($request->ip()));
        RateLimiter::for('horizon-auth', static fn(Request $request): Limit => $isLocal
            ? Limit::none()
            : Limit::perMinute(self::HORIZON_AUTH_FAILURES_PER_MINUTE)
                ->by('horizon-auth:' . ($request->ip() ?? 'unknown'))
                ->after(static fn(Response $response): bool => $response->getStatusCode() === Response::HTTP_UNAUTHORIZED));
    }

    private function registerApiLimiter(bool $isLocal): void
    {
        RateLimiter::for('api', static function (Request $request) use ($isLocal): Limit {
            if ($isLocal) {
                return Limit::none();
            }

            $user = $request->attributes->get(AuthenticatedUser::REQUEST_ATTRIBUTE);
            $rateLimitKey = $user instanceof AuthenticatedUser ? 'user:' . $user->id : 'ip:' . ($request->ip() ?? 'unknown');

            return Limit::perMinute(self::API_PER_MINUTE)->by($rateLimitKey);
        });
    }

    private function registerServiceCallerLimiter(bool $isLocal): void
    {
        RateLimiter::for(ThrottleServiceCallerMiddleware::LIMITER, static function (Request $request) use ($isLocal): Limit {
            if ($isLocal) {
                return Limit::none();
            }

            $caller = $request->attributes->get(AuthenticateServiceCallerMiddleware::CALLER_ATTRIBUTE);
            if (! \is_string($caller)) {
                throw new LogicException('ThrottleServiceCallerMiddleware must run after AuthenticateServiceCallerMiddleware.');
            }

            return Limit::perMinute(self::API_PER_MINUTE)->by('caller:' . $caller);
        });
    }

    private function registerQueueLimiters(): void
    {
        RateLimiter::for(ServiceRateLimiter::SHOPWIRED_API, static fn(): Limit => Limit::perMinute(55));
        RateLimiter::for(ServiceRateLimiter::SHOPWIRED_API_BULK, static fn(): Limit => Limit::perMinute(20));
        RateLimiter::for(ServiceRateLimiter::SHOPWIRED_IMAGE_DOWNLOAD, static fn(): Limit => Limit::perSecond(ImportMissingMastersUseCase::DOWNLOADS_PER_SECOND));
    }
}

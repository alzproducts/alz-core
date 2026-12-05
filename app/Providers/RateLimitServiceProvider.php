<?php

declare(strict_types=1);

namespace App\Providers;

use App\Infrastructure\Jobs\Middleware\ServiceRateLimiter;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Override;

final class RateLimitServiceProvider extends ServiceProvider
{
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

        RateLimiter::for('webhooks', static fn(Request $request): Limit => $isLocal ? Limit::none() : Limit::perMinute(300)->by($request->ip()));
        RateLimiter::for('global', static fn(Request $request): Limit => $isLocal ? Limit::none() : Limit::perMinute(120)->by($request->ip()));
        RateLimiter::for('public-default', static fn(Request $request): Limit => $isLocal ? Limit::none() : Limit::perMinute(5)->by($request->ip()));
    }

    private function registerApiLimiter(bool $isLocal): void
    {
        RateLimiter::for('api', static function (Request $request) use ($isLocal): Limit {
            if ($isLocal) {
                return Limit::none();
            }

            $user = $request->user();

            if ($user !== null) {
                $identifier = $user->getAuthIdentifier();
                $rateLimitKey = \is_string($identifier) || \is_int($identifier)
                    ? (string) $identifier
                    : $request->ip();
            } else {
                $rateLimitKey = $request->ip();
            }

            return Limit::perMinute(60)->by($rateLimitKey);
        });
    }

    private function registerQueueLimiters(): void
    {
        RateLimiter::for(ServiceRateLimiter::SHOPWIRED_API, static fn(): Limit => Limit::perMinute(55));
        RateLimiter::for(ServiceRateLimiter::SHOPWIRED_API_BULK, static fn(): Limit => Limit::perMinute(20));
    }
}

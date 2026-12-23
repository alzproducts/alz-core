<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\Middleware;

use App\Application\Conversion\Enums\AdPlatform;
use App\Domain\Exceptions\Api\TransientApiFailure;
use App\Infrastructure\Jobs\AbstractJob;
use Closure;
use Illuminate\Cache\RateLimiter;

final class ServiceCircuitBreaker
{
    private const int MAX_FAILURES = 10;

    private const int DECAY_SECONDS = 300;

    private function __construct(
        private readonly string $serviceKey,
    ) {}

    public static function shopwired(): self
    {
        return new self('shopwired');
    }

    public static function helpscout(): self
    {
        return new self('helpscout');
    }

    public static function linnworks(): self
    {
        return new self('linnworks');
    }

    public static function mixpanel(): self
    {
        return new self('mixpanel');
    }

    public static function reviewsio(): self
    {
        return new self('reviewsio');
    }

    public static function googleAds(): self
    {
        return new self('google-ads');
    }

    public static function bingAdsRest(): self
    {
        return new self('bing-ads-rest');
    }

    public static function forAdPlatform(AdPlatform $platform): self
    {
        return match ($platform) {
            AdPlatform::Google => self::googleAds(),
            AdPlatform::Bing => self::bingAdsRest(),
        };
    }

    /**
     * @throws TransientApiFailure
     */
    public function handle(AbstractJob $job, Closure $next): void
    {
        $limiter = \app(RateLimiter::class);
        $key = 'service_circuit_breaker:' . $this->serviceKey;

        if ($limiter->tooManyAttempts($key, self::MAX_FAILURES)) {
            $job->release($limiter->availableIn($key) + 3);

            return;
        }

        try {
            $next($job);
        } catch (TransientApiFailure $e) {
            $limiter->hit($key, self::DECAY_SECONDS);

            throw $e;
        }
    }
}

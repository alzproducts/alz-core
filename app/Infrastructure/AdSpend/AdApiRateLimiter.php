<?php

declare(strict_types=1);

namespace App\Infrastructure\AdSpend;

use App\Application\Conversion\Enums\AdPlatform;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use Illuminate\Contracts\Redis\Factory as RedisFactory;
use Illuminate\Contracts\Redis\LimiterTimeoutException;
use Throwable;

/**
 * Caps report API calls per ad platform across every worker, so a month-by-month backfill cannot burst the platform's quota.
 */
final readonly class AdApiRateLimiter
{
    private const string KEY_PREFIX = 'ad-api-limiter:';

    private const int CALLS_PER_MINUTE = 10;

    // One whole window, so a day-by-day sync past CALLS_PER_MINUTE waits for the next window instead of failing and restarting.
    private const int WAIT_SECONDS = 60;

    public function __construct(
        private RedisFactory $redis,
        private AdPlatform $platform,
        private string $serviceName,
    ) {}

    /**
     * @throws ExternalServiceUnavailableException when Redis fails or no slot frees within the wait, so the job retries later
     */
    public function acquire(): void
    {
        try {
            $this->redis->connection()->throttle(self::KEY_PREFIX . $this->platform->value)
                ->allow(self::CALLS_PER_MINUTE)->every(60)->block(self::WAIT_SECONDS)
                ->then(static fn(): bool => true);
        } catch (LimiterTimeoutException $e) {
            throw new ExternalServiceUnavailableException($this->serviceName, 60, $e);
        } catch (Throwable $e) {
            throw new ExternalServiceUnavailableException($this->serviceName, null, $e);
        }
    }
}

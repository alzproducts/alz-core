<?php

declare(strict_types=1);

namespace App\Infrastructure\BingAds;

use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use Illuminate\Contracts\Redis\Factory as RedisFactory;
use Illuminate\Contracts\Redis\LimiterTimeoutException;
use Throwable;

/**
 * Caps Reporting API submissions and downloads across every worker, so a month-by-month backfill cannot burst the account's quota.
 */
final readonly class BingAdsReportRateLimiter
{
    private const string KEY = 'bing-ads-report-limiter';

    private const string SERVICE_NAME = 'Bing Ads REST';

    private const int CALLS_PER_MINUTE = 10;

    private const int WAIT_SECONDS = 30;

    public function __construct(private RedisFactory $redis) {}

    /**
     * @throws ExternalServiceUnavailableException when Redis fails or no slot frees within the wait, so the job retries later
     */
    public function acquire(): void
    {
        try {
            $this->redis->connection()->throttle(self::KEY)
                ->allow(self::CALLS_PER_MINUTE)->every(60)->block(self::WAIT_SECONDS)
                ->then(static fn(): bool => true);
        } catch (LimiterTimeoutException $e) {
            throw new ExternalServiceUnavailableException(self::SERVICE_NAME, 60, $e, refusedByOwnLimiter: true);
        } catch (Throwable $e) {
            throw new ExternalServiceUnavailableException(self::SERVICE_NAME, null, $e, refusedByOwnLimiter: true);
        }
    }
}

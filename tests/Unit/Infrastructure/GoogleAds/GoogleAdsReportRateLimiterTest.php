<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\GoogleAds;

use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Infrastructure\GoogleAds\GoogleAdsReportRateLimiter;
use Illuminate\Contracts\Redis\Factory as RedisFactory;
use Mockery;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

#[CoversClass(GoogleAdsReportRateLimiter::class)]
final class GoogleAdsReportRateLimiterTest extends TestCase
{
    #[Test]
    public function an_unreachable_redis_fails_closed_so_the_job_retries(): void
    {
        $redis = Mockery::mock(RedisFactory::class);
        $redis->shouldReceive('connection')->once()->andThrow(new RuntimeException('no such connection'));

        $this->expectException(ExternalServiceUnavailableException::class);

        new GoogleAdsReportRateLimiter($redis)->acquire();
    }
}

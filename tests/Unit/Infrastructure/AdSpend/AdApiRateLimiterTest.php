<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\AdSpend;

use App\Application\Conversion\Enums\AdPlatform;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Infrastructure\AdSpend\AdApiRateLimiter;
use Illuminate\Contracts\Redis\Factory as RedisFactory;
use Mockery;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

#[CoversClass(AdApiRateLimiter::class)]
final class AdApiRateLimiterTest extends TestCase
{
    #[Test]
    public function an_unreachable_redis_fails_closed_so_the_job_retries(): void
    {
        $redis = Mockery::mock(RedisFactory::class);
        $redis->shouldReceive('connection')->once()->andThrow(new RuntimeException('no such connection'));

        $this->expectException(ExternalServiceUnavailableException::class);

        new AdApiRateLimiter($redis, AdPlatform::Google, 'Google Ads')->acquire();
    }
}

<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Shopwired;

use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Infrastructure\Shopwired\Enums\ShopwiredTraffic;
use App\Infrastructure\Shopwired\ShopwiredRateLimiter;
use Illuminate\Support\Sleep;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use RedisException;
use Tests\Support\Shopwired\ScriptedLimiterRedis;
use Tests\TestCase;

#[CoversClass(ShopwiredRateLimiter::class)]
final class ShopwiredRateLimiterWaitTest extends TestCase
{
    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        Sleep::fake();
    }

    #[Override]
    protected function tearDown(): void
    {
        Sleep::fake(false);
        parent::tearDown();
    }

    #[Test]
    public function a_background_job_waits_for_the_next_window(): void
    {
        ScriptedLimiterRedis::limiter([9_000, 10_000, 0])->acquire(ShopwiredTraffic::Background);

        Sleep::assertSequence([Sleep::for(9_000)->milliseconds(), Sleep::for(10_000)->milliseconds()]);
    }

    #[Test]
    public function a_background_job_fails_once_its_wait_is_spent(): void
    {
        $this->assertRefusedAfterSleeping(ShopwiredTraffic::Background, [10_000, 10_000, 1], 2);
    }

    #[Test]
    public function a_web_request_waits_out_the_last_moments_of_a_window(): void
    {
        ScriptedLimiterRedis::limiter([1_500, 0])->acquire(ShopwiredTraffic::Web);

        Sleep::assertSequence([Sleep::for(1_500)->milliseconds()]);
    }

    #[Test]
    public function a_web_request_fails_at_once_when_the_next_window_is_over_2_seconds_away(): void
    {
        $this->assertRefusedAfterSleeping(ShopwiredTraffic::Web, [2_001], 0);
    }

    #[Test]
    public function a_redis_failure_refuses_the_call(): void
    {
        $this->assertRefusedAfterSleeping(ShopwiredTraffic::Background, [new RedisException('gone')], 0);
    }

    /** @param list<int|RedisException> $answers */
    private function assertRefusedAfterSleeping(ShopwiredTraffic $traffic, array $answers, int $sleeps): void
    {
        try {
            ScriptedLimiterRedis::limiter($answers)->acquire($traffic);
            $this->fail('The limiter granted a slot.');
        } catch (ExternalServiceUnavailableException) {
            Sleep::assertSleptTimes($sleeps);
        }
    }
}

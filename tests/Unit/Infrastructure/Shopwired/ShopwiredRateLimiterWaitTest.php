<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Shopwired;

use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Shared\ValueObjects\Deadline;
use App\Infrastructure\Shopwired\Enums\ShopwiredTraffic;
use App\Infrastructure\Shopwired\ShopwiredRateLimiter;
use App\Infrastructure\Support\RunningJob;
use Carbon\CarbonImmutable;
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
        ScriptedLimiterRedis::limiter([9_000, 3_000, 0])->acquire(ShopwiredTraffic::Background);

        Sleep::assertSequence([Sleep::for(9_000)->milliseconds(), Sleep::for(3_000)->milliseconds()]);
    }

    #[Test]
    public function a_background_job_fails_once_its_wait_is_spent(): void
    {
        $this->assertRefusedAfterSleeping(ShopwiredTraffic::Background, [10_000, 10_000], 1);
    }

    #[Test]
    public function a_web_request_waits_out_the_end_of_a_window(): void
    {
        ScriptedLimiterRedis::limiter([4_000, 0])->acquire(ShopwiredTraffic::Web);

        Sleep::assertSequence([Sleep::for(4_000)->milliseconds()]);
    }

    #[Test]
    public function a_web_request_fails_at_once_when_the_next_window_is_over_5_seconds_away(): void
    {
        $this->assertRefusedAfterSleeping(ShopwiredTraffic::Web, [5_001], 0);
    }

    #[Test]
    public function a_free_slot_is_left_for_others_when_the_job_is_about_to_end(): void
    {
        $this->freezeTime();
        $redis = new ScriptedLimiterRedis();
        $job = new RunningJob();
        $acquire = static fn() => $redis->asLimiter($job)->acquire(ShopwiredTraffic::Background);

        $job->runUntil(Deadline::after(CarbonImmutable::now(), 5), $acquire);
        self::assertSame(1, $redis->asked);

        try {
            $job->runUntil(Deadline::after(CarbonImmutable::now(), 4), $acquire);
            self::fail('The limiter granted a slot.');
        } catch (ExternalServiceUnavailableException) {
            self::assertSame(1, $redis->asked);
        }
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

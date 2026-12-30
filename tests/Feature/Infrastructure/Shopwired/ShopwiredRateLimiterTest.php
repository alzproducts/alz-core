<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Shopwired;

use App\Infrastructure\Shopwired\Enums\ShopwiredTraffic;
use App\Infrastructure\Shopwired\ShopwiredRateLimiter;
use App\Infrastructure\Support\RunningJob;
use Illuminate\Contracts\Redis\Factory as RedisFactory;
use Illuminate\Support\Str;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\NullLogger;
use Tests\TestCase;

#[CoversClass(ShopwiredRateLimiter::class)]
#[Group('redis')]
final class ShopwiredRateLimiterTest extends TestCase
{
    private const int WINDOW_MS = 10_000;

    private string $key;

    private ShopwiredRateLimiter $limiter;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->key = 'shopwired-limiter:test-' . Str::uuid()->toString();
        $this->limiter = new ShopwiredRateLimiter($this->app->make(RedisFactory::class), new NullLogger(), new RunningJob(), $this->key);
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->deleteWindow();
        parent::tearDown();
    }

    #[Test]
    public function a_19th_request_within_10_seconds_gets_no_slot(): void
    {
        $this->assertGranted(ShopwiredTraffic::Web, 18);

        $this->assertRefusedUntilTheWindowEnds(ShopwiredTraffic::Web);
        $this->assertRefusedUntilTheWindowEnds(ShopwiredTraffic::Background);
    }

    #[Test]
    public function background_jobs_stop_at_12_slots_while_web_requests_still_get_the_other_6(): void
    {
        $this->assertGranted(ShopwiredTraffic::Background, 12);
        $this->assertRefusedUntilTheWindowEnds(ShopwiredTraffic::Background);

        $this->assertGranted(ShopwiredTraffic::Web, 6);
        $this->assertRefusedUntilTheWindowEnds(ShopwiredTraffic::Web);
    }

    #[Test]
    public function the_next_window_grants_slots_again(): void
    {
        $this->assertGranted(ShopwiredTraffic::Web, 18);
        $this->assertRefusedUntilTheWindowEnds(ShopwiredTraffic::Web);

        $this->deleteWindow();

        $this->assertGranted(ShopwiredTraffic::Background, 12);
    }

    private function assertGranted(ShopwiredTraffic $traffic, int $times): void
    {
        for ($i = 1; $i <= $times; ++$i) {
            $this->assertNull($this->limiter->tryAcquire($traffic), "{$traffic->value} request {$i}");
        }
    }

    private function assertRefusedUntilTheWindowEnds(ShopwiredTraffic $traffic): void
    {
        $nextWindowMs = $this->limiter->tryAcquire($traffic);

        $this->assertNotNull($nextWindowMs);
        $this->assertGreaterThan(0, $nextWindowMs);
        $this->assertLessThanOrEqual(self::WINDOW_MS, $nextWindowMs);
    }

    private function deleteWindow(): void
    {
        $this->app->make(RedisFactory::class)->connection(ShopwiredRateLimiter::CONNECTION)->command('del', [$this->key]);
    }
}

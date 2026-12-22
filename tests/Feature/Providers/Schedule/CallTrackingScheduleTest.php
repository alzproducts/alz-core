<?php

declare(strict_types=1);

namespace Tests\Feature\Providers\Schedule;

use App\Infrastructure\CallTracking\Repositories\EloquentCallTrackingQueryRepository;
use App\Providers\Schedule\CallTrackingScheduleServiceProvider;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** @see CallTrackingScheduleServiceProvider */
#[CoversNothing]
final class CallTrackingScheduleTest extends TestCase
{
    private const int SWEEP_INTERVAL_HOURS = 1;

    #[Test]
    public function the_collision_sweep_runs_hourly_on_one_server(): void
    {
        $event = \array_find(
            $this->app->make(Schedule::class)->events(),
            static fn(Event $e): bool => $e->description === 'detect-call-attribution-collisions',
        );

        $this->assertInstanceOf(Event::class, $event);
        $this->assertSame('0 * * * *', $event->expression);
        $this->assertTrue($event->onOneServer);
        $this->assertTrue($event->withoutOverlapping);
    }

    #[Test]
    public function the_stale_action_sweep_runs_every_five_minutes_on_one_server(): void
    {
        $event = \array_find(
            $this->app->make(Schedule::class)->events(),
            static fn(Event $e): bool => $e->description === 'cleanup-stale-call-tracking-actions',
        );

        $this->assertInstanceOf(Event::class, $event);
        $this->assertSame('*/5 * * * *', $event->expression);
        $this->assertTrue($event->onOneServer);
        $this->assertTrue($event->withoutOverlapping);
    }

    #[Test]
    public function each_sweep_looks_back_over_earlier_sweeps_so_late_visits_still_surface(): void
    {
        $this->assertGreaterThan(self::SWEEP_INTERVAL_HOURS, EloquentCallTrackingQueryRepository::LOOKBACK_HOURS);
    }
}

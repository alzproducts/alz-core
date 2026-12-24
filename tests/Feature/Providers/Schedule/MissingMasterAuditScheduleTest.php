<?php

declare(strict_types=1);

namespace Tests\Feature\Providers\Schedule;

use App\Infrastructure\Jobs\Catalog\ReconcileMissingMastersJob;
use App\Providers\Schedule\ProductImageScheduleServiceProvider;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** @see ProductImageScheduleServiceProvider */
#[CoversNothing]
final class MissingMasterAuditScheduleTest extends TestCase
{
    #[Test]
    public function the_audit_runs_every_six_hours_from_midnight_in_london_on_one_server_without_overlap(): void
    {
        $event = $this->event();
        $summerDay = CarbonImmutable::parse('2027-06-15 00:00:00', 'Europe/London');

        $dueHours = \array_values(\array_filter(\range(0, 23), function (int $hour) use ($event, $summerDay): bool {
            $this->travelTo($summerDay->setTime($hour, 0));

            return $event->isDue($this->app);
        }));

        $this->assertSame([0, 6, 12, 18], $dueHours);
        $this->assertStringStartsWith('0 ', $event->expression);
        $this->assertTrue($event->onOneServer);
        $this->assertTrue($event->withoutOverlapping);
    }

    #[Test]
    public function the_scheduled_event_queues_the_audit(): void
    {
        \config(['cache.default' => 'array']);
        Queue::fake();

        $this->event()->run($this->app);

        $this->assertCount(1, Queue::pushed(ReconcileMissingMastersJob::class));
    }

    private function event(): Event
    {
        $event = \array_find(
            $this->app->make(Schedule::class)->events(),
            static fn(Event $event): bool => $event->description === 'reconcile-missing-masters',
        );
        $this->assertInstanceOf(Event::class, $event);

        return $event;
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Providers\Schedule;

use App\Infrastructure\Jobs\Catalog\CleanupOrphanedImagesJob;
use App\Infrastructure\Jobs\Catalog\ReconcileImageHealthJob;
use App\Providers\Schedule\ProductImageScheduleServiceProvider;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** @see ProductImageScheduleServiceProvider */
#[CoversNothing]
final class ImageMaintenanceScheduleTest extends TestCase
{
    #[Test]
    public function the_health_check_runs_once_a_week(): void
    {
        $this->assertSame(
            ['2027-06-02 02:00', '2027-06-09 02:00', '2027-06-16 02:00', '2027-06-23 02:00', '2027-06-30 02:00'],
            $this->dueHoursInJune('reconcile-image-health'),
        );
    }

    #[Test]
    public function the_clean_up_runs_once_a_month(): void
    {
        $this->assertSame(['2027-06-01 03:00'], $this->dueHoursInJune('cleanup-orphaned-images'));
    }

    /** @return iterable<string, array{string, class-string}> */
    public static function jobs(): iterable
    {
        yield 'health check' => ['reconcile-image-health', ReconcileImageHealthJob::class];
        yield 'clean-up' => ['cleanup-orphaned-images', CleanupOrphanedImagesJob::class];
    }

    /** @param class-string $job */
    #[Test]
    #[DataProvider('jobs')]
    public function the_scheduled_event_queues_its_job_on_one_server_without_overlap(string $name, string $job): void
    {
        \config(['cache.default' => 'array']);
        Queue::fake();
        $event = $this->event($name);

        $event->run($this->app);

        $this->assertCount(1, Queue::pushed($job));
        $this->assertTrue($event->onOneServer);
        $this->assertTrue($event->withoutOverlapping);
    }

    /** @return list<string> each hour of June 2027 in London in which the event is due */
    private function dueHoursInJune(string $name): array
    {
        $event = $this->event($name);
        $this->assertStringStartsWith('0 ', $event->expression);
        $start = CarbonImmutable::parse('2027-06-01 00:00', 'Europe/London');
        $due = [];

        foreach (\range(0, 30 * 24 - 1) as $hour) {
            $time = $start->addHours($hour);
            $this->travelTo($time);
            if ($event->isDue($this->app)) {
                $due[] = $time->format('Y-m-d H:i');
            }
        }

        return $due;
    }

    private function event(string $name): Event
    {
        $event = \array_find(
            $this->app->make(Schedule::class)->events(),
            static fn(Event $event): bool => $event->description === $name,
        );
        $this->assertInstanceOf(Event::class, $event);

        return $event;
    }
}

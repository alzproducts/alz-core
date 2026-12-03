<?php

declare(strict_types=1);

namespace Tests\Feature\Providers\Schedule;

use App\Infrastructure\Jobs\Linnworks\SyncLinnworksOrderRelationsJob;
use App\Infrastructure\Jobs\Linnworks\SyncLinnworksRefundsReturnsJob;
use App\Providers\Schedule\LinnworksScheduleServiceProvider;
use DateTimeImmutable;
use Illuminate\Bus\UniqueLock;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Service providers are excluded from coverage, so this covers nothing.
 *
 * @see LinnworksScheduleServiceProvider
 */
#[CoversNothing]
final class LinnworksScheduleTest extends TestCase
{
    #[Test]
    public function the_order_relation_sync_runs_hourly_and_queues_its_job(): void
    {
        Queue::fake();
        $event = \array_find(
            $this->app->make(Schedule::class)->events(),
            static fn(Event $e): bool => $e->description === 'sync-linnworks-order-relations',
        );
        $this->assertInstanceOf(Event::class, $event);
        $this->assertSame('0 * * * *', $event->expression);
        $this->assertTrue($event->onOneServer);

        $event->run($this->app);

        $jobs = \array_values(Queue::pushed(SyncLinnworksOrderRelationsJob::class)->all());
        $this->assertCount(1, $jobs);
        new UniqueLock(Cache::driver())->release($jobs[0]);
    }

    #[Test]
    public function the_refund_and_return_sync_runs_hourly_over_the_last_7_days(): void
    {
        $job = $this->runRefundsReturnsEntry('sync-linnworks-refunds-returns', '0 * * * *');

        $now = new DateTimeImmutable('2026-12-05 03:00:00');
        $this->assertSame($now->modify('-7 days')->format(\DATE_ATOM), $job->from?->format(\DATE_ATOM));
        $this->assertSame($now->format(\DATE_ATOM), $job->to?->format(\DATE_ATOM));
    }

    #[Test]
    public function the_weekly_refund_and_return_sync_is_a_full_sync(): void
    {
        $job = $this->runRefundsReturnsEntry('sync-linnworks-refunds-returns-weekly', '0 3 * * 6');

        $this->assertNull($job->from);
        $this->assertNull($job->to);
    }

    private function runRefundsReturnsEntry(string $name, string $expression): SyncLinnworksRefundsReturnsJob
    {
        Queue::fake();
        $this->travelTo(new DateTimeImmutable('2026-12-05 03:00:00'));
        $event = \array_find(
            $this->app->make(Schedule::class)->events(),
            static fn(Event $e): bool => $e->description === $name,
        );
        $this->assertInstanceOf(Event::class, $event);
        $this->assertSame($expression, $event->expression);
        $this->assertTrue($event->onOneServer);

        $event->run($this->app);

        $jobs = \array_values(Queue::pushed(SyncLinnworksRefundsReturnsJob::class)->all());
        $this->assertCount(1, $jobs);
        $this->assertInstanceOf(SyncLinnworksRefundsReturnsJob::class, $jobs[0]);
        new UniqueLock(Cache::driver())->release($jobs[0]);

        return $jobs[0];
    }
}

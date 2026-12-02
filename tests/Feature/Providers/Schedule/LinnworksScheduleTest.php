<?php

declare(strict_types=1);

namespace Tests\Feature\Providers\Schedule;

use App\Infrastructure\Jobs\Linnworks\SyncLinnworksOrderRelationsJob;
use App\Providers\Schedule\LinnworksScheduleServiceProvider;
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
}

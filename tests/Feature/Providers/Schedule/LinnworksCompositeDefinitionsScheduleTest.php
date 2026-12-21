<?php

declare(strict_types=1);

namespace Tests\Feature\Providers\Schedule;

use App\Application\Contracts\Linnworks\StockDashboardsClientInterface;
use App\Application\Linnworks\DTOs\CompositeDefinitionDTO;
use App\Domain\ValueObjects\Guid;
use App\Infrastructure\Jobs\Linnworks\SyncCompositeDefinitionsJob;
use App\Providers\Schedule\LinnworksScheduleServiceProvider;
use Illuminate\Bus\UniqueLock;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** @see LinnworksScheduleServiceProvider */
#[CoversNothing]
final class LinnworksCompositeDefinitionsScheduleTest extends TestCase
{
    use DatabaseTransactions;

    private const string PACK = '6f1c1a52-1d3e-4a8e-9c1b-0d6f3f1a2b01';

    private const string COMPONENT = '6f1c1a52-1d3e-4a8e-9c1b-0d6f3f1a2b02';

    #[Test]
    public function the_daily_entry_queues_a_job_that_upserts_the_definitions(): void
    {
        $job = $this->runScheduledEntry();
        $quantities = [2.0, 3.0];
        $this->mock(StockDashboardsClientInterface::class, static function (MockInterface $mock) use (&$quantities): void {
            $mock->expects('getCompositeDefinitions')->twice()->andReturnUsing(static function () use (&$quantities): array {
                return [new CompositeDefinitionDTO(new Guid(self::PACK), new Guid(self::COMPONENT), (float) \array_shift($quantities))];
            });
        });

        $this->app->call([$job, 'handle']);
        $this->assertSame(['2.0000'], $this->storedQuantities());

        $this->app->call([$job, 'handle']);
        $this->assertSame(['3.0000'], $this->storedQuantities());
    }

    private function runScheduledEntry(): SyncCompositeDefinitionsJob
    {
        Queue::fake();
        $event = \array_find(
            $this->app->make(Schedule::class)->events(),
            static fn(Event $e): bool => $e->description === 'sync-linnworks-composite-definitions',
        );
        $this->assertInstanceOf(Event::class, $event);
        $this->assertSame('0 0 * * *', $event->expression);
        $this->assertTrue($event->onOneServer);

        $event->run($this->app);

        $jobs = \array_values(Queue::pushed(SyncCompositeDefinitionsJob::class)->all());
        $this->assertCount(1, $jobs);
        $this->assertInstanceOf(SyncCompositeDefinitionsJob::class, $jobs[0]);
        new UniqueLock(Cache::driver())->release($jobs[0]);

        return $jobs[0];
    }

    /** @return list<string> */
    private function storedQuantities(): array
    {
        /** @var list<string> */
        return DB::table('linnworks.composite_definitions')
            ->where('pack_stock_item_id', self::PACK)
            ->where('component_stock_item_id', self::COMPONENT)
            ->pluck('quantity')
            ->all();
    }
}

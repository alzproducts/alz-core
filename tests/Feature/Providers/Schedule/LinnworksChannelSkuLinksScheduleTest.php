<?php

declare(strict_types=1);

namespace Tests\Feature\Providers\Schedule;

use App\Application\Contracts\Linnworks\StockDashboardsClientInterface;
use App\Application\Linnworks\DTOs\ChannelSkuLinkDTO;
use App\Domain\ValueObjects\Guid;
use App\Infrastructure\Jobs\Linnworks\SyncChannelSkuLinksJob;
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
final class LinnworksChannelSkuLinksScheduleTest extends TestCase
{
    use DatabaseTransactions;

    private const string STOCK_ITEM = '6f1c1a52-1d3e-4a8e-9c1b-0d6f3f1a2b01';

    #[Test]
    public function syncs_linnworks_channel_sku_links_daily(): void
    {
        $job = $this->runScheduledEntry();
        $channelSkus = ['CAL-OLD', 'CAL-NEW'];
        $this->mock(StockDashboardsClientInterface::class, static function (MockInterface $mock) use (&$channelSkus): void {
            $mock->expects('getChannelSkuLinks')->twice()->andReturnUsing(static function () use (&$channelSkus): array {
                return [new ChannelSkuLinkDTO(new Guid(self::STOCK_ITEM), 'DATAIMPORTEXPORT', 'ShopWired', (string) \array_shift($channelSkus))];
            });
        });

        $this->app->call([$job, 'handle']);
        $this->assertSame(['CAL-OLD'], $this->storedChannelSkus());

        $this->app->call([$job, 'handle']);
        $this->assertSame(['CAL-NEW'], $this->storedChannelSkus());
    }

    private function runScheduledEntry(): SyncChannelSkuLinksJob
    {
        Queue::fake();
        $event = \array_find(
            $this->app->make(Schedule::class)->events(),
            static fn(Event $e): bool => $e->description === 'sync-linnworks-channel-sku-links',
        );
        $this->assertInstanceOf(Event::class, $event);
        $this->assertSame('0 0 * * *', $event->expression);
        $this->assertTrue($event->onOneServer);

        $event->run($this->app);

        $jobs = \array_values(Queue::pushed(SyncChannelSkuLinksJob::class)->all());
        $this->assertCount(1, $jobs);
        $this->assertInstanceOf(SyncChannelSkuLinksJob::class, $jobs[0]);
        new UniqueLock(Cache::driver())->release($jobs[0]);

        return $jobs[0];
    }

    /** @return list<string> */
    private function storedChannelSkus(): array
    {
        /** @var list<string> */
        return DB::table('linnworks.channel_sku_links')->where('stock_item_id', self::STOCK_ITEM)->pluck('channel_sku')->all();
    }
}

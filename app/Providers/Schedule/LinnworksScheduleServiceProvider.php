<?php

declare(strict_types=1);

namespace App\Providers\Schedule;

use App\Application\Linnworks\Enums\OrderSyncTier;
use App\Domain\ValueObjects\DateRange;
use App\Infrastructure\Jobs\Linnworks\SyncAllOpenLinnworksOrdersJob;
use App\Infrastructure\Jobs\Linnworks\SyncAllPurchaseOrdersJob;
use App\Infrastructure\Jobs\Linnworks\SyncArchivedStockItemFlagsJob;
use App\Infrastructure\Jobs\Linnworks\SyncArchivedStockItemsJob;
use App\Infrastructure\Jobs\Linnworks\SyncChannelSkuLinksJob;
use App\Infrastructure\Jobs\Linnworks\SyncCompositeDefinitionsJob;
use App\Infrastructure\Jobs\Linnworks\SyncCompositeStockItemFlagsJob;
use App\Infrastructure\Jobs\Linnworks\SyncFastPurchaseOrdersJob;
use App\Infrastructure\Jobs\Linnworks\SyncLinnworksOrderRelationsJob;
use App\Infrastructure\Jobs\Linnworks\SyncLinnworksOrdersByCursorJob;
use App\Infrastructure\Jobs\Linnworks\SyncLinnworksOrdersJob;
use App\Infrastructure\Jobs\Linnworks\SyncLinnworksRefundsReturnsJob;
use App\Infrastructure\Jobs\Linnworks\SyncLinnworksStockItemsJob;
use App\Infrastructure\Jobs\Linnworks\SyncLinnworksSuppliersJob;
use App\Infrastructure\Jobs\Linnworks\SyncPurchaseOrdersByDateRangeJob;
use App\Infrastructure\Jobs\Linnworks\SyncStockItemsWithCursorJob;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\ServiceProvider;
use RuntimeException;

final class LinnworksScheduleServiceProvider extends ServiceProvider
{
    /**
     * @throws RuntimeException
     */
    public function boot(): void
    {
        $this->registerStockSchedules();
        $this->registerOrderSchedules();
        $this->registerPurchaseOrderSchedules();
    }

    private function registerStockSchedules(): void
    {
        Schedule::job(new SyncLinnworksStockItemsJob())
            ->name('sync-linnworks-stock-items')
            ->daily()->onOneServer()->withoutOverlapping(60);

        Schedule::job(new SyncLinnworksSuppliersJob())
            ->name('sync-linnworks-suppliers')
            ->hourly()->onOneServer()->withoutOverlapping(10);

        $this->registerArchivedFlagsSchedule();
        $this->registerCompositeFlagsSchedule();
        $this->registerCompositeDefinitionsSchedule();
        $this->registerChannelSkuLinksSchedule();
        $this->registerArchivedItemsSchedule();

        Schedule::job(new SyncStockItemsWithCursorJob())
            ->name('sync-stock-items-with-cursor')
            ->everyFiveMinutes()->onOneServer()->withoutOverlapping(5);
    }

    private function registerArchivedFlagsSchedule(): void
    {
        Schedule::job(new SyncArchivedStockItemFlagsJob())
            ->name('sync-archived-stock-item-flags')
            ->hourly()->onOneServer()->withoutOverlapping(10);
    }

    private function registerCompositeFlagsSchedule(): void
    {
        Schedule::job(new SyncCompositeStockItemFlagsJob())
            ->name('sync-composite-stock-item-flags')
            ->hourly()->onOneServer()->withoutOverlapping(10);
    }

    private function registerCompositeDefinitionsSchedule(): void
    {
        Schedule::job(new SyncCompositeDefinitionsJob())
            ->name('sync-linnworks-composite-definitions')
            ->daily()->onOneServer()->withoutOverlapping(30);
    }

    private function registerChannelSkuLinksSchedule(): void
    {
        Schedule::job(new SyncChannelSkuLinksJob())
            ->name('sync-linnworks-channel-sku-links')
            ->daily()->onOneServer()->withoutOverlapping(30);
    }

    private function registerArchivedItemsSchedule(): void
    {
        Schedule::job(new SyncArchivedStockItemsJob())
            ->name('sync-archived-stock-items')
            ->weeklyOn(0, '02:00')->onOneServer()->withoutOverlapping(120);
    }

    private function registerOrderSchedules(): void
    {
        $this->registerOrderCursorSchedule();
        $this->registerOrderTierSchedules();
        $this->registerOpenOrdersSchedule();
        $this->registerOrderRelationsSchedule();
        $this->registerRefundsReturnsSchedules();
    }

    private function registerRefundsReturnsSchedules(): void
    {
        Schedule::call(static function (): void {
            SyncLinnworksRefundsReturnsJob::dispatch(new DateRange(
                \now()->subDays(7)->toDateTimeImmutable(),
                \now()->toDateTimeImmutable(),
            ));
        })->name('sync-linnworks-refunds-returns')->hourly()->onOneServer()->withoutOverlapping(10)
            // intentional: both modes share one unique lock, so an hourly dispatch here would drop the weekly full sync.
            ->skip(static fn(): bool => \now()->isSaturday() && \now()->hour === 3);

        Schedule::call(static function (): void {
            SyncLinnworksRefundsReturnsJob::dispatch();
        })->name('sync-linnworks-refunds-returns-weekly')->weeklyOn(6, '03:00')->onOneServer()->withoutOverlapping(60);
    }

    private function registerOrderRelationsSchedule(): void
    {
        Schedule::job(new SyncLinnworksOrderRelationsJob())
            ->name('sync-linnworks-order-relations')
            ->hourly()->onOneServer()->withoutOverlapping(10);
    }

    private function registerOrderCursorSchedule(): void
    {
        Schedule::job(new SyncLinnworksOrdersByCursorJob())
            ->name('sync-linnworks-orders-cursor')
            ->everyMinute()->onOneServer()->withoutOverlapping(2);
    }

    private function registerOrderTierSchedules(): void
    {
        Schedule::job(new SyncLinnworksOrdersJob(OrderSyncTier::Hourly))
            ->name('sync-linnworks-orders-hourly')
            ->hourly()->onOneServer()->withoutOverlapping(15);

        Schedule::job(new SyncLinnworksOrdersJob(OrderSyncTier::Daily))
            ->name('sync-linnworks-orders-daily')
            ->daily()->onOneServer()->withoutOverlapping(30);

        Schedule::job(new SyncLinnworksOrdersJob(OrderSyncTier::Weekly))
            ->name('sync-linnworks-orders-weekly')
            ->weekly()->onOneServer()->withoutOverlapping(60);

        Schedule::job(new SyncLinnworksOrdersJob(OrderSyncTier::Monthly))
            ->name('sync-linnworks-orders-monthly')
            ->weeklyOn(3)->onOneServer()->withoutOverlapping(60);
    }

    private function registerOpenOrdersSchedule(): void
    {
        Schedule::job(new SyncAllOpenLinnworksOrdersJob())
            ->name('sync-all-open-linnworks-orders')
            ->hourly()->onOneServer()->withoutOverlapping(5);
    }

    private function registerPurchaseOrderSchedules(): void
    {
        Schedule::job(new SyncFastPurchaseOrdersJob())
            ->name('sync-fast-purchase-orders')
            ->everyFiveMinutes()->onOneServer()->withoutOverlapping(5);

        Schedule::call(static function (): void {
            SyncPurchaseOrdersByDateRangeJob::dispatch(
                \now()->subDays(7)->startOfDay()->toDateTimeImmutable(),
                \now()->toDateTimeImmutable(),
            );
        })->name('sync-purchase-orders-daily')->daily()->onOneServer()->withoutOverlapping(30);

        Schedule::job(new SyncAllPurchaseOrdersJob())
            ->name('sync-all-purchase-orders-quarterly')
            ->quarterly()->onOneServer()->withoutOverlapping(300);
    }
}

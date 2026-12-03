<?php

declare(strict_types=1);

namespace App\Providers\Schedule;

use App\Application\Linnworks\Enums\OrderSyncTier;
use App\Domain\ValueObjects\DateRange;
use App\Infrastructure\Jobs\Linnworks\SyncAllOpenLinnworksOrdersJob;
use App\Infrastructure\Jobs\Linnworks\SyncAllPurchaseOrdersJob;
use App\Infrastructure\Jobs\Linnworks\SyncArchivedStockItemFlagsJob;
use App\Infrastructure\Jobs\Linnworks\SyncArchivedStockItemsJob;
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

/**
 * Linnworks Integration Schedule Definitions
 *
 * Syncs ~4k stock items with extended properties from Linnworks to PostgreSQL.
 * Used for inventory lookups and order enrichment.
 */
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

    /**
     * Register stock item and supplier sync schedules.
     */
    private function registerStockSchedules(): void
    {
        // DAILY: Full stock item sync at midnight UTC — safety net for cursor-based sync
        Schedule::job(new SyncLinnworksStockItemsJob())
            ->name('sync-linnworks-stock-items')
            ->daily()->onOneServer()->withoutOverlapping(60);

        // HOURLY: Supplier directory sync — full-replace, small dataset
        Schedule::job(new SyncLinnworksSuppliersJob())
            ->name('sync-linnworks-suppliers')
            ->hourly()->onOneServer()->withoutOverlapping(10);

        $this->registerArchivedFlagsSchedule();
        $this->registerCompositeFlagsSchedule();
        $this->registerArchivedItemsSchedule();

        // EVERY 5 MIN: Cursor-based incremental stock item sync
        Schedule::job(new SyncStockItemsWithCursorJob())
            ->name('sync-stock-items-with-cursor')
            ->everyFiveMinutes()->onOneServer()->withoutOverlapping(5);
    }

    /**
     * Register hourly archived/logically-deleted flag sync.
     */
    private function registerArchivedFlagsSchedule(): void
    {
        // HOURLY: Archived/logically-deleted flag sync — targeted bulk update
        Schedule::job(new SyncArchivedStockItemFlagsJob())
            ->name('sync-archived-stock-item-flags')
            ->hourly()->onOneServer()->withoutOverlapping(10);
    }

    /**
     * Register hourly composite stock item flag sync.
     */
    private function registerCompositeFlagsSchedule(): void
    {
        // HOURLY: Composite parent flag sync — targeted bulk update via SQL Dashboards
        Schedule::job(new SyncCompositeStockItemFlagsJob())
            ->name('sync-composite-stock-item-flags')
            ->hourly()->onOneServer()->withoutOverlapping(10);
    }

    /**
     * Register weekly full sync of archived/logically-deleted stock items.
     *
     * Offset to Sunday 02:00 UTC — the default weekly() slot (Sunday 00:00)
     * collides with the daily() active sync, and midnight is the peak hour
     * for Linnworks background jobs. Two hours later still falls in the
     * lowest-traffic window while decoupling from the active sync window.
     */
    private function registerArchivedItemsSchedule(): void
    {
        // WEEKLY (Sunday 02:00 UTC): Full sync of archived/deleted stock items
        // via SQL Dashboards — these are filtered out of the Inventory REST API.
        Schedule::job(new SyncArchivedStockItemsJob())
            ->name('sync-archived-stock-items')
            ->weeklyOn(0, '02:00')->onOneServer()->withoutOverlapping(120);
    }

    /**
     * Register Linnworks order sync schedules (multi-tier redundancy).
     */
    private function registerOrderSchedules(): void
    {
        $this->registerOrderCursorSchedule();
        $this->registerOrderTierSchedules();
        $this->registerOpenOrdersSchedule();
        $this->registerOrderRelationsSchedule();
        $this->registerRefundsReturnsSchedules();
    }

    /**
     * Register the refund and return sync: hourly over a 7-day window, and a weekly full sync that recovers any outage
     * or edit the window misses. Dates are computed when each entry runs.
     */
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

        // WEEKLY (Saturday 03:00 UTC): clear of the Sunday archived-item and Wednesday monthly order runs
        Schedule::call(static function (): void {
            SyncLinnworksRefundsReturnsJob::dispatch();
        })->name('sync-linnworks-refunds-returns-weekly')->weeklyOn(6, '03:00')->onOneServer()->withoutOverlapping(60);
    }

    /**
     * Register the hourly order relation mirror, its own entry so an order sync failure never holds it up.
     */
    private function registerOrderRelationsSchedule(): void
    {
        Schedule::job(new SyncLinnworksOrderRelationsJob())
            ->name('sync-linnworks-order-relations')
            ->hourly()->onOneServer()->withoutOverlapping(10);
    }

    /**
     * Register the minute-level cursor order sync.
     */
    private function registerOrderCursorSchedule(): void
    {
        // EVERY MINUTE: Cursor-based incremental order sync
        Schedule::job(new SyncLinnworksOrdersByCursorJob())
            ->name('sync-linnworks-orders-cursor')
            ->everyMinute()->onOneServer()->withoutOverlapping(2);
    }

    /**
     * Register hourly/daily/weekly/monthly order sync tiers.
     */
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

        // WEEKLY (offset Wednesday): Widest safety net — 28 day lookback
        Schedule::job(new SyncLinnworksOrdersJob(OrderSyncTier::Monthly))
            ->name('sync-linnworks-orders-monthly')
            ->weeklyOn(3)->onOneServer()->withoutOverlapping(60);
    }

    /**
     * Register hourly open orders backup sync.
     */
    private function registerOpenOrdersSchedule(): void
    {
        // HOURLY: Backup sync for all open orders via SQL API + v2 REST fetch
        Schedule::job(new SyncAllOpenLinnworksOrdersJob())
            ->name('sync-all-open-linnworks-orders')
            ->hourly()->onOneServer()->withoutOverlapping(5);
    }

    /**
     * Register purchase order sync schedules.
     */
    private function registerPurchaseOrderSchedules(): void
    {
        // EVERY 5 MIN: Fast PO sync — OPEN/PENDING/PARTIAL (6mo) + DELIVERED today
        Schedule::job(new SyncFastPurchaseOrdersJob())
            ->name('sync-fast-purchase-orders')
            ->everyFiveMinutes()->onOneServer()->withoutOverlapping(5);

        // DAILY: Normal PO sync — last 7 days, dates calculated at execution time
        Schedule::call(static function (): void {
            SyncPurchaseOrdersByDateRangeJob::dispatch(
                \now()->subDays(7)->startOfDay()->toDateTimeImmutable(),
                \now()->toDateTimeImmutable(),
            );
        })->name('sync-purchase-orders-daily')->daily()->onOneServer()->withoutOverlapping(30);

        // QUARTERLY: Full PO backfill — all POs, all statuses, safety net
        Schedule::job(new SyncAllPurchaseOrdersJob())
            ->name('sync-all-purchase-orders-quarterly')
            ->quarterly()->onOneServer()->withoutOverlapping(300);
    }
}

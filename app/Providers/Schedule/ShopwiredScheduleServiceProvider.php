<?php

declare(strict_types=1);

namespace App\Providers\Schedule;

use App\Infrastructure\Jobs\Shopwired\CleanupWebhookEventsJob;
use App\Infrastructure\Jobs\Shopwired\ProcessExpiredSalesJob;
use App\Infrastructure\Jobs\Shopwired\ProcessShopwiredWebhookHealthJob;
use App\Infrastructure\Jobs\Shopwired\ReconcileBulkSaleStateJob;
use App\Infrastructure\Jobs\Shopwired\ReconcileShopwiredProductsJob;
use App\Infrastructure\Jobs\Shopwired\SyncShopwiredBrandsJob;
use App\Infrastructure\Jobs\Shopwired\SyncShopwiredCategoriesJob;
use App\Infrastructure\Jobs\Shopwired\SyncShopwiredCustomersJob;
use App\Infrastructure\Jobs\Shopwired\SyncShopwiredOrdersJob;
use App\Infrastructure\Jobs\Shopwired\SyncShopwiredProductsJob;
use Carbon\Carbon;
use Closure;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\ServiceProvider;
use RuntimeException;

final class ShopwiredScheduleServiceProvider extends ServiceProvider
{
    /**
     * @throws RuntimeException
     */
    public function boot(): void
    {
        $skipDuringMonthlySync = $this->createMonthlySyncWindowCheck();

        $this->registerOrderSchedules($skipDuringMonthlySync);
        $this->registerCustomerSchedules($skipDuringMonthlySync);
        $this->registerProductSchedules();
        $this->registerCategorySchedules();
        $this->registerBrandSchedules();
        $this->registerWebhookHealthSchedule();
        $this->registerWebhookCleanupSchedule();
        $this->registerExpiredSalesSchedule();
        $this->registerSaleReconciliationSchedule();
    }

    private function createMonthlySyncWindowCheck(): Closure
    {
        return static function (): bool {
            $ukTime = Carbon::now('Europe/London');

            return $ukTime->isSunday()
                && $ukTime->day <= 7
                && $ukTime->hour >= 1
                && $ukTime->hour < 8;
        };
    }

    /**
     * @throws RuntimeException
     */
    private function registerOrderSchedules(Closure $skipDuringMonthlySync): void
    {
        $this->registerMonthlyFullOrderSync();

        Schedule::job(new SyncShopwiredOrdersJob(maxPages: 1))
            ->name('sync-shopwired-orders-hourly')
            ->hourly()
            ->onOneServer()
            ->withoutOverlapping(5)
            ->skip($skipDuringMonthlySync);

        Schedule::job(new SyncShopwiredOrdersJob(maxPages: 5))
            ->name('sync-shopwired-orders-quick')
            ->everySixHours()
            ->onOneServer()
            ->withoutOverlapping(5)
            ->skip($skipDuringMonthlySync);
    }

    /**
     * @throws RuntimeException
     */
    private function registerMonthlyFullOrderSync(): void
    {
        Schedule::job(new SyncShopwiredOrdersJob())
            ->name('sync-shopwired-orders-full')
            ->cron('0 1 * * 0')
            ->timezone('Europe/London')
            ->when(static fn(): bool => Carbon::now('Europe/London')->day <= 7)
            ->onOneServer()
            ->withoutOverlapping(260);
    }

    private function registerCategorySchedules(): void
    {
        Schedule::job(new SyncShopwiredCategoriesJob())
            ->name('sync-shopwired-categories')
            ->dailyAt('08:00')
            ->timezone('Europe/London')
            ->onOneServer()
            ->withoutOverlapping(5);
    }

    private function registerBrandSchedules(): void
    {
        Schedule::job(new SyncShopwiredBrandsJob())
            ->name('sync-shopwired-brands')
            ->dailyAt('08:05')
            ->timezone('Europe/London')
            ->onOneServer()
            ->withoutOverlapping(5);
    }

    /**
     * @throws RuntimeException
     */
    private function registerWebhookHealthSchedule(): void
    {
        Schedule::job(new ProcessShopwiredWebhookHealthJob())
            ->name('check-shopwired-webhook-health')
            ->dailyAt('03:00')
            ->timezone('Europe/London')
            ->onOneServer();
    }

    private function registerWebhookCleanupSchedule(): void
    {
        Schedule::job(new CleanupWebhookEventsJob())
            ->name('cleanup-shopwired-webhook-events')
            ->weeklyOn(Carbon::SUNDAY, '02:00')
            ->timezone('Europe/London')
            ->onOneServer();
    }

    private function registerExpiredSalesSchedule(): void
    {
        Schedule::job(new ProcessExpiredSalesJob())
            ->name('check-expired-sales')
            ->hourly()
            ->onOneServer();
    }

    private function registerSaleReconciliationSchedule(): void
    {
        Schedule::job(new ReconcileBulkSaleStateJob())
            ->name('reconcile-sale-state')
            ->hourly()
            ->onOneServer();
    }

    /**
     * @throws RuntimeException
     */
    private function registerCustomerSchedules(Closure $skipDuringMonthlySync): void
    {
        Schedule::job(new SyncShopwiredCustomersJob())
            ->name('sync-shopwired-customers-full')
            ->cron('0 6 * * 0')
            ->timezone('Europe/London')
            ->when(static fn(): bool => Carbon::now('Europe/London')->day <= 7)
            ->onOneServer()
            ->withoutOverlapping(160);

        Schedule::job(new SyncShopwiredCustomersJob(maxTradePages: 5, maxNonTradePages: 5))
            ->name('sync-shopwired-customers-quick')
            ->everySixHours()
            ->onOneServer()
            ->withoutOverlapping(5)
            ->skip($skipDuringMonthlySync);
    }

    /**
     * @throws RuntimeException
     */
    private function registerProductSchedules(): void
    {
        Schedule::job(new SyncShopwiredProductsJob())
            ->name('sync-shopwired-products')
            ->dailyAt('09:00')
            ->timezone('Europe/London')
            ->onOneServer()
            ->withoutOverlapping(20);

        Schedule::job(new ReconcileShopwiredProductsJob())
            ->name('reconcile-shopwired-products')
            ->cron('30 9 * * 0')
            ->timezone('Europe/London')
            ->when(static fn(): bool => Carbon::now('Europe/London')->day <= 7)
            ->onOneServer()
            ->withoutOverlapping(10);
    }
}

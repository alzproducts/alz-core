<?php

declare(strict_types=1);

namespace App\Providers\Schedule;

use App\Infrastructure\Jobs\Inventory\ProcessStuckSkuChangesJob;
use App\Infrastructure\Jobs\Inventory\SyncDeltaStockToShopwiredJob;
use App\Infrastructure\Jobs\Inventory\SyncFullStockToShopwiredJob;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\ServiceProvider;
use RuntimeException;

final class InventoryScheduleServiceProvider extends ServiceProvider
{
    /**
     * @throws RuntimeException
     */
    public function boot(): void
    {
        Schedule::job(new SyncDeltaStockToShopwiredJob())
            ->name('sync-delta-stock-to-shopwired')
            ->everyFiveMinutes()
            ->onOneServer()
            ->withoutOverlapping(5);

        Schedule::job(new SyncFullStockToShopwiredJob())
            ->name('sync-full-stock-to-shopwired')
            ->everyTenMinutes()
            ->onOneServer()
            ->withoutOverlapping(10);

        Schedule::job(new ProcessStuckSkuChangesJob())
            ->name('alert-stuck-sku-changes')
            ->everyFiveMinutes()
            ->onOneServer()
            ->withoutOverlapping(5);
    }
}

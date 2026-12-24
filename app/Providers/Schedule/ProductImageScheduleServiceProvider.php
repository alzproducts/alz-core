<?php

declare(strict_types=1);

namespace App\Providers\Schedule;

use App\Infrastructure\Jobs\Catalog\CleanupOrphanedImagesJob;
use App\Infrastructure\Jobs\Catalog\ReconcileImageHealthJob;
use App\Infrastructure\Jobs\Catalog\ReconcileMissingMastersJob;
use App\Infrastructure\Jobs\Catalog\ReconcileStaleShopCopiesJob;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\ServiceProvider;
use RuntimeException;

final class ProductImageScheduleServiceProvider extends ServiceProvider
{
    private const string EVERY_SIX_HOURS_FROM_MIDNIGHT_BEFORE_THE_GOOGLE_PRODUCT_FEED = '0 0,6,12,18 * * *';

    /**
     * @throws RuntimeException
     */
    public function boot(): void
    {
        $this->registerStaleShopCopySchedule();
        $this->registerMissingMasterSchedule();
        $this->registerImageHealthSchedule();
        $this->registerOrphanedImageSchedule();
    }

    /**
     * @throws RuntimeException
     */
    private function registerStaleShopCopySchedule(): void
    {
        Schedule::job(new ReconcileStaleShopCopiesJob())
            ->name('reconcile-stale-shop-copies')
            ->hourly()
            ->timezone('Europe/London')
            ->onOneServer()
            ->withoutOverlapping(30);
    }

    /**
     * @throws RuntimeException
     */
    private function registerMissingMasterSchedule(): void
    {
        Schedule::job(new ReconcileMissingMastersJob())
            ->name('reconcile-missing-masters')
            ->cron(self::EVERY_SIX_HOURS_FROM_MIDNIGHT_BEFORE_THE_GOOGLE_PRODUCT_FEED)
            ->timezone('Europe/London')
            ->onOneServer()
            ->withoutOverlapping(30);
    }

    /**
     * @throws RuntimeException
     */
    private function registerImageHealthSchedule(): void
    {
        Schedule::job(new ReconcileImageHealthJob())
            ->name('reconcile-image-health')
            ->weeklyOn(CarbonInterface::WEDNESDAY, '02:00')
            ->timezone('Europe/London')
            ->onOneServer()
            ->withoutOverlapping(30);
    }

    /**
     * @throws RuntimeException
     */
    private function registerOrphanedImageSchedule(): void
    {
        Schedule::job(new CleanupOrphanedImagesJob())
            ->name('cleanup-orphaned-images')
            ->monthlyOn(1, '03:00')
            ->timezone('Europe/London')
            ->onOneServer()
            ->withoutOverlapping(30);
    }
}

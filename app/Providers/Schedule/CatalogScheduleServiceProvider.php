<?php

declare(strict_types=1);

namespace App\Providers\Schedule;

use App\Infrastructure\Jobs\Catalog\CleanupOrphanedImagesJob;
use App\Infrastructure\Jobs\Catalog\ReconcileImageHealthJob;
use App\Infrastructure\Jobs\Catalog\ReconcileMissingMastersJob;
use App\Infrastructure\Jobs\Catalog\ReconcileStaleShopCopiesJob;
use App\Infrastructure\Jobs\Catalog\SyncAdsExcludeLabelJob;
use App\Infrastructure\Jobs\Catalog\SyncAvailabilityFiltersJob;
use App\Infrastructure\Jobs\Catalog\SyncBestSellerLabelJob;
use App\Infrastructure\Jobs\Catalog\SyncBestSellersCategoryJob;
use App\Infrastructure\Jobs\Catalog\SyncCreditTierLabelJob;
use App\Infrastructure\Jobs\Catalog\SyncMarginTierLabelJob;
use App\Infrastructure\Jobs\Catalog\SyncOffersFiltersJob;
use App\Infrastructure\Jobs\Catalog\SyncProductSortOrdersJob;
use App\Infrastructure\Jobs\Catalog\SyncRatingFiltersJob;
use App\Infrastructure\Jobs\Catalog\SyncRelatedProductsJob;
use App\Infrastructure\Jobs\Catalog\SyncShippingOffersFiltersJob;
use App\Infrastructure\Jobs\Catalog\SyncShippingOptionsFiltersJob;
use App\Infrastructure\Jobs\Catalog\SyncVatReliefFiltersJob;
use App\Presentation\Console\Commands\CheckProductListFragmentDriftCommand;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\ServiceProvider;
use RuntimeException;

final class CatalogScheduleServiceProvider extends ServiceProvider
{
    private const string EVERY_TEN_MINUTES_BETWEEN_FULL_STOCK_SYNCS = '5-59/10 * * * *';

    private const string EVERY_TEN_MINUTES_AFTER_SHIPPING_OPTIONS_SYNC = '7-59/10 * * * *';

    private const string EVERY_SIX_HOURS_FROM_MIDNIGHT_BEFORE_THE_GOOGLE_PRODUCT_FEED = '0 0,6,12,18 * * *';

    /**
     * @throws RuntimeException
     */
    public function boot(): void
    {
        $this->registerRatingFilterSchedule();
        $this->registerVatReliefFilterSchedule();
        $this->registerOffersFilterSchedule();
        $this->registerShippingOffersFilterSchedule();
        $this->registerShippingOptionsFilterSchedule();
        $this->registerAvailabilityFilterSchedule();
        $this->registerProductSortOrderSyncSchedule();
        $this->registerBestSellersCategorySchedule();
        $this->registerBestSellerLabelSchedule();
        $this->registerRelatedProductsSyncSchedule();
        $this->registerMarginTierLabelSchedule();
        $this->registerCreditTierLabelSchedule();
        $this->registerAdsExcludeLabelSchedule();
        $this->registerProductListFragmentDriftSchedule();
        $this->registerStaleShopCopySchedule();
        $this->registerMissingMasterSchedule();
        $this->registerImageHealthSchedule();
        $this->registerOrphanedImageSchedule();
    }

    /**
     * @throws RuntimeException
     */
    private function registerRatingFilterSchedule(): void
    {
        Schedule::job(new SyncRatingFiltersJob())
            ->name('sync-rating-filters')
            ->hourly()
            ->timezone('Europe/London')
            ->onOneServer()
            ->withoutOverlapping(30);
    }

    /**
     * @throws RuntimeException
     */
    private function registerVatReliefFilterSchedule(): void
    {
        Schedule::job(new SyncVatReliefFiltersJob())
            ->name('sync-vat-relief-filters')
            ->hourly()
            ->timezone('Europe/London')
            ->onOneServer()
            ->withoutOverlapping(30);
    }

    /**
     * @throws RuntimeException
     */
    private function registerOffersFilterSchedule(): void
    {
        Schedule::job(new SyncOffersFiltersJob())
            ->name('sync-offers-filters')
            ->hourly()
            ->timezone('Europe/London')
            ->onOneServer()
            ->withoutOverlapping(30);
    }

    /**
     * @throws RuntimeException
     */
    private function registerShippingOffersFilterSchedule(): void
    {
        Schedule::job(new SyncShippingOffersFiltersJob())
            ->name('sync-shipping-offers-filters')
            ->hourly()
            ->timezone('Europe/London')
            ->onOneServer()
            ->withoutOverlapping(30);
    }

    /**
     * @throws RuntimeException
     */
    private function registerShippingOptionsFilterSchedule(): void
    {
        Schedule::job(new SyncShippingOptionsFiltersJob())
            ->name('sync-shipping-options-filters')
            ->cron(self::EVERY_TEN_MINUTES_BETWEEN_FULL_STOCK_SYNCS)
            ->timezone('Europe/London')
            ->onOneServer()
            ->withoutOverlapping(10);
    }

    /**
     * @throws RuntimeException
     */
    private function registerAvailabilityFilterSchedule(): void
    {
        Schedule::job(new SyncAvailabilityFiltersJob())
            ->name('sync-availability-filters')
            ->cron(self::EVERY_TEN_MINUTES_AFTER_SHIPPING_OPTIONS_SYNC)
            ->timezone('Europe/London')
            ->onOneServer()
            ->withoutOverlapping(10);
    }

    /**
     * @throws RuntimeException
     */
    private function registerProductSortOrderSyncSchedule(): void
    {
        Schedule::job(new SyncProductSortOrdersJob())
            ->name('sync-product-sort-orders')
            ->dailyAt('04:00')
            ->timezone('Europe/London')
            ->onOneServer()
            ->withoutOverlapping(30);
    }

    /**
     * @throws RuntimeException
     */
    private function registerBestSellersCategorySchedule(): void
    {
        Schedule::job(new SyncBestSellersCategoryJob())
            ->name('sync-best-sellers-category')
            ->dailyAt('04:00')
            ->timezone('Europe/London')
            ->onOneServer()
            ->withoutOverlapping(30);
    }

    /**
     * @throws RuntimeException
     */
    private function registerBestSellerLabelSchedule(): void
    {
        Schedule::job(new SyncBestSellerLabelJob())
            ->name('sync-best-seller-label')
            ->dailyAt('04:15')
            ->timezone('Europe/London')
            ->onOneServer()
            ->withoutOverlapping(30);
    }

    /**
     * @throws RuntimeException
     */
    private function registerRelatedProductsSyncSchedule(): void
    {
        Schedule::job(new SyncRelatedProductsJob())
            ->name('sync-related-products')
            ->dailyAt('04:30')
            ->timezone('Europe/London')
            ->onOneServer()
            ->withoutOverlapping(60);
    }

    /**
     * @throws RuntimeException
     */
    private function registerAdsExcludeLabelSchedule(): void
    {
        Schedule::job(new SyncAdsExcludeLabelJob())
            ->name('sync-ads-exclude-label')
            ->dailyAt('05:15')
            ->timezone('Europe/London')
            ->onOneServer()
            ->withoutOverlapping(30);
    }

    /**
     * @throws RuntimeException
     */
    private function registerMarginTierLabelSchedule(): void
    {
        Schedule::job(new SyncMarginTierLabelJob())
            ->name('sync-margin-tier-label')
            ->dailyAt('04:45')
            ->timezone('Europe/London')
            ->onOneServer()
            ->withoutOverlapping(30);
    }

    /**
     * @throws RuntimeException
     */
    private function registerCreditTierLabelSchedule(): void
    {
        Schedule::job(new SyncCreditTierLabelJob())
            ->name('sync-credit-tier-label')
            ->dailyAt('05:00')
            ->timezone('Europe/London')
            ->onOneServer()
            ->withoutOverlapping(30);
    }

    /**
     * @throws RuntimeException
     */
    private function registerProductListFragmentDriftSchedule(): void
    {
        Schedule::command(CheckProductListFragmentDriftCommand::class)
            ->name('check-product-list-fragment-drift')
            ->hourly()
            ->timezone('Europe/London')
            ->onOneServer()
            ->withoutOverlapping(30);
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

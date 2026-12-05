<?php

declare(strict_types=1);

namespace App\Providers\Schedule;

use App\Infrastructure\Jobs\Catalog\SyncCreditProductPopularityRankingSnapshotJob;
use App\Infrastructure\Jobs\Catalog\SyncProductPopularityRankingSnapshotJob;
use App\Infrastructure\Jobs\Catalog\SyncSkuPopularityRankingSnapshotJob;
use Carbon\Carbon;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\ServiceProvider;
use RuntimeException;

final class PopularitySnapshotScheduleServiceProvider extends ServiceProvider
{
    /**
     * @throws RuntimeException
     */
    public function boot(): void
    {
        $this->registerProductPopularityRankingSnapshotSchedule();
        $this->registerSkuPopularityRankingSnapshotSchedule();
        $this->registerCreditProductPopularityRankingSnapshotSchedule();
    }

    /**
     * @throws RuntimeException
     */
    private function registerProductPopularityRankingSnapshotSchedule(): void
    {
        Schedule::job(new SyncProductPopularityRankingSnapshotJob())
            ->name('sync-product-popularity-ranking-snapshot')
            ->weeklyOn(Carbon::SUNDAY, '03:00')
            ->timezone('Europe/London')
            ->onOneServer()
            ->withoutOverlapping(60);
    }

    /**
     * @throws RuntimeException
     */
    private function registerSkuPopularityRankingSnapshotSchedule(): void
    {
        Schedule::job(new SyncSkuPopularityRankingSnapshotJob())
            ->name('sync-sku-popularity-ranking-snapshot')
            ->weeklyOn(Carbon::SUNDAY, '03:00')
            ->timezone('Europe/London')
            ->onOneServer()
            ->withoutOverlapping(60);
    }

    /**
     * @throws RuntimeException
     */
    private function registerCreditProductPopularityRankingSnapshotSchedule(): void
    {
        Schedule::job(new SyncCreditProductPopularityRankingSnapshotJob())
            ->name('sync-credit-product-popularity-ranking-snapshot')
            ->weeklyOn(Carbon::SUNDAY, '03:00')
            ->timezone('Europe/London')
            ->onOneServer()
            ->withoutOverlapping(60);
    }
}

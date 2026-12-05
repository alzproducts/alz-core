<?php

declare(strict_types=1);

namespace App\Providers\Schedule;

use App\Infrastructure\Jobs\ReviewsIo\SyncProductRatingsJob;
use App\Infrastructure\Jobs\ReviewsIo\UpdateShopwiredRatingsJob;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\ServiceProvider;
use RuntimeException;

final class ReviewsIoScheduleServiceProvider extends ServiceProvider
{
    /**
     * @throws RuntimeException
     */
    public function boot(): void
    {
        $this->registerRatingsSyncSchedule();
    }

    /**
     * @throws RuntimeException
     */
    private function registerRatingsSyncSchedule(): void
    {
        Schedule::job(new SyncProductRatingsJob())
            ->name('reviews-io-sync-ratings-stage-1')
            ->cron('0 */4 * * *')
            ->timezone('Europe/London')
            ->onOneServer()
            ->withoutOverlapping(15);

        Schedule::job(new UpdateShopwiredRatingsJob())
            ->name('reviews-io-sync-ratings-stage-2')
            ->cron('30 */4 * * *')
            ->timezone('Europe/London')
            ->onOneServer()
            ->withoutOverlapping(30);
    }
}

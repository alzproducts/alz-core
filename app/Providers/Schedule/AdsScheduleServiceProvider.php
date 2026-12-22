<?php

declare(strict_types=1);

namespace App\Providers\Schedule;

use App\Application\Conversion\Enums\AdPlatform;
use App\Infrastructure\Jobs\AdSpend\SyncAdProductDailySpendJob;
use App\Infrastructure\Jobs\Mixpanel\SyncBingAdsToMixpanelJob;
use App\Infrastructure\Jobs\Mixpanel\SyncCampaignLookupTableJob;
use App\Infrastructure\Jobs\Mixpanel\SyncGoogleAdsToMixpanelJob;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\ServiceProvider;
use RuntimeException;

final class AdsScheduleServiceProvider extends ServiceProvider
{
    private const int PRODUCT_SPEND_WEEKLY_REFRESH_DAYS = 30;

    /**
     * @throws RuntimeException
     */
    public function boot(): void
    {
        $this->registerCampaignLookupSchedule();
        $this->registerGoogleAdsSchedules();
        $this->registerBingAdsSchedules();
    }

    /**
     * @throws RuntimeException
     */
    private function registerCampaignLookupSchedule(): void
    {
        Schedule::job(new SyncCampaignLookupTableJob())
            ->twiceDaily(first: 7, second: 19)
            ->timezone('Europe/London')
            ->onOneServer()
            ->withoutOverlapping(10);
    }

    /**
     * @throws RuntimeException
     */
    private function registerGoogleAdsSchedules(): void
    {
        $this->scheduleGoogleAdsDailySync();
        $this->scheduleGoogleAdsWeeklySync();
        $this->scheduleGoogleAdsMonthlySync();
        $this->scheduleGoogleAdsProductSpendNightlyRefresh();
        $this->scheduleGoogleAdsProductSpendWeeklyRefresh();
    }

    /** @throws RuntimeException */
    private function scheduleGoogleAdsDailySync(): void
    {
        Schedule::call(static function (): void {
            $yesterday = new DateTimeImmutable('yesterday');
            SyncGoogleAdsToMixpanelJob::dispatch($yesterday, $yesterday);
        })
            ->name('sync-google-ads-daily')
            ->dailyAt('08:00')
            ->timezone('Europe/London')
            ->onOneServer()
            ->withoutOverlapping(10);
    }

    /** @throws RuntimeException */
    private function scheduleGoogleAdsWeeklySync(): void
    {
        Schedule::call(static function (): void {
            $to = new DateTimeImmutable('yesterday');
            $from = new DateTimeImmutable('-15 days');
            SyncGoogleAdsToMixpanelJob::dispatch($from, $to);
        })
            ->name('sync-google-ads-weekly')
            ->weeklyOn(0, '06:00')
            ->timezone('UTC')
            ->onOneServer()
            ->withoutOverlapping(60);
    }

    /** @throws RuntimeException */
    private function scheduleGoogleAdsMonthlySync(): void
    {
        Schedule::call(static function (): void {
            $from = new DateTimeImmutable('first day of -2 months');
            $to = new DateTimeImmutable('last day of previous month');
            SyncGoogleAdsToMixpanelJob::dispatch($from, $to);
        })
            ->name('sync-google-ads-monthly')
            ->lastDayOfMonth('04:00')
            ->timezone('UTC')
            ->onOneServer()
            ->withoutOverlapping(120);
    }

    /** @throws RuntimeException */
    private function scheduleGoogleAdsProductSpendNightlyRefresh(): void
    {
        Schedule::call(static fn() => self::dispatchProductSpendSync(AdPlatform::Google, \config()->integer('google-ads.product_spend_refresh_days')))
            ->name('sync-google-ads-product-spend-nightly')
            ->dailyAt('03:15')
            ->timezone('Europe/London')
            ->onOneServer()
            ->withoutOverlapping(30);
    }

    /** @throws RuntimeException */
    private function scheduleGoogleAdsProductSpendWeeklyRefresh(): void
    {
        Schedule::call(static fn() => self::dispatchProductSpendSync(AdPlatform::Google, self::PRODUCT_SPEND_WEEKLY_REFRESH_DAYS))
            ->name('sync-google-ads-product-spend-weekly')
            ->weeklyOn(0, '05:15')
            ->timezone('Europe/London')
            ->onOneServer()
            ->withoutOverlapping(60);
    }

    /**
     * @throws RuntimeException
     */
    private function registerBingAdsSchedules(): void
    {
        $this->scheduleBingAdsDailySync();
        $this->scheduleBingAdsWeeklySync();
        $this->scheduleBingAdsMonthlySync();
        $this->scheduleBingAdsProductSpendNightlyRefresh();
        $this->scheduleBingAdsProductSpendWeeklyRefresh();
    }

    /** @throws RuntimeException */
    private function scheduleBingAdsDailySync(): void
    {
        Schedule::call(static function (): void {
            $yesterday = new DateTimeImmutable('yesterday');
            SyncBingAdsToMixpanelJob::dispatch($yesterday, $yesterday);
        })
            ->name('sync-bing-ads-daily')
            ->dailyAt('08:05')
            ->timezone('Europe/London')
            ->onOneServer()
            ->withoutOverlapping(15);
    }

    /** @throws RuntimeException */
    private function scheduleBingAdsWeeklySync(): void
    {
        Schedule::call(static function (): void {
            $to = new DateTimeImmutable('yesterday');
            $from = new DateTimeImmutable('-15 days');
            SyncBingAdsToMixpanelJob::dispatch($from, $to);
        })
            ->name('sync-bing-ads-weekly')
            ->weeklyOn(0, '06:30')
            ->timezone('UTC')
            ->onOneServer()
            ->withoutOverlapping(90);
    }

    /** @throws RuntimeException */
    private function scheduleBingAdsMonthlySync(): void
    {
        Schedule::call(static function (): void {
            $from = new DateTimeImmutable('first day of -2 months');
            $to = new DateTimeImmutable('last day of previous month');
            SyncBingAdsToMixpanelJob::dispatch($from, $to);
        })
            ->name('sync-bing-ads-monthly')
            ->lastDayOfMonth('04:30')
            ->timezone('UTC')
            ->onOneServer()
            ->withoutOverlapping(180);
    }

    /** @throws RuntimeException */
    private function scheduleBingAdsProductSpendNightlyRefresh(): void
    {
        Schedule::call(static fn() => self::dispatchProductSpendSync(AdPlatform::Bing, \config()->integer('bing-ads.product_spend_refresh_days')))
            ->name('sync-bing-ads-product-spend-nightly')
            ->dailyAt('03:20')
            ->timezone('Europe/London')
            ->onOneServer()
            ->withoutOverlapping(30);
    }

    /** @throws RuntimeException */
    private function scheduleBingAdsProductSpendWeeklyRefresh(): void
    {
        Schedule::call(static fn() => self::dispatchProductSpendSync(AdPlatform::Bing, self::PRODUCT_SPEND_WEEKLY_REFRESH_DAYS))
            ->name('sync-bing-ads-product-spend-weekly')
            ->weeklyOn(0, '05:20')
            ->timezone('Europe/London')
            ->onOneServer()
            ->withoutOverlapping(60);
    }

    private static function dispatchProductSpendSync(AdPlatform $platform, int $days): void
    {
        $today = CarbonImmutable::today();
        SyncAdProductDailySpendJob::dispatch(
            $platform,
            $today->subDays($days)->toDateTimeImmutable(),
            $today->subDay()->toDateTimeImmutable(),
        );
    }
}

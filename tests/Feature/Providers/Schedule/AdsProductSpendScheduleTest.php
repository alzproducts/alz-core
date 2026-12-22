<?php

declare(strict_types=1);

namespace Tests\Feature\Providers\Schedule;

use App\Application\Conversion\Enums\AdPlatform;
use App\Infrastructure\Jobs\AdSpend\SyncAdProductDailySpendJob;
use App\Providers\Schedule\AdsScheduleServiceProvider;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** @see AdsScheduleServiceProvider */
#[CoversNothing]
final class AdsProductSpendScheduleTest extends TestCase
{
    #[Test]
    public function the_nightly_google_product_spend_sync_pulls_the_configured_trailing_window(): void
    {
        \config()->set('google-ads.product_spend_refresh_days', 7);

        $job = $this->runEvent(AdPlatform::Google, 'sync-google-ads-product-spend-nightly', '15 3 * * *');

        $this->assertSame('2026-11-30', $job->from->format('Y-m-d'));
        $this->assertSame('2026-12-06', $job->to->format('Y-m-d'));
    }

    #[Test]
    public function the_nightly_google_product_spend_sync_pulls_the_trailing_ten_days_by_default(): void
    {
        $job = $this->runEvent(AdPlatform::Google, 'sync-google-ads-product-spend-nightly', '15 3 * * *');

        $this->assertSame('2026-11-27', $job->from->format('Y-m-d'));
        $this->assertSame('2026-12-06', $job->to->format('Y-m-d'));
    }

    #[Test]
    public function the_weekly_google_product_spend_sync_pulls_the_trailing_thirty_days(): void
    {
        $job = $this->runEvent(AdPlatform::Google, 'sync-google-ads-product-spend-weekly', '15 5 * * 0');

        $this->assertSame('2026-11-07', $job->from->format('Y-m-d'));
        $this->assertSame('2026-12-06', $job->to->format('Y-m-d'));
    }

    #[Test]
    public function the_nightly_bing_product_spend_sync_pulls_the_configured_trailing_window(): void
    {
        \config()->set('bing-ads.product_spend_refresh_days', 7);

        $job = $this->runEvent(AdPlatform::Bing, 'sync-bing-ads-product-spend-nightly', '20 3 * * *');

        $this->assertSame('2026-11-30', $job->from->format('Y-m-d'));
        $this->assertSame('2026-12-06', $job->to->format('Y-m-d'));
    }

    #[Test]
    public function the_nightly_bing_window_defaults_to_ten_days(): void
    {
        $this->assertSame(10, \config()->integer('bing-ads.product_spend_refresh_days'));
    }

    #[Test]
    public function the_weekly_bing_product_spend_sync_pulls_the_trailing_thirty_days(): void
    {
        $job = $this->runEvent(AdPlatform::Bing, 'sync-bing-ads-product-spend-weekly', '20 5 * * 0');

        $this->assertSame('2026-11-07', $job->from->format('Y-m-d'));
        $this->assertSame('2026-12-06', $job->to->format('Y-m-d'));
    }

    private function runEvent(AdPlatform $platform, string $name, string $expression): SyncAdProductDailySpendJob
    {
        Queue::fake();
        $this->travelTo('2026-12-07 03:20:00');

        $event = \array_find($this->app->make(Schedule::class)->events(), static fn(Event $e): bool => $e->description === $name);
        $this->assertInstanceOf(Event::class, $event);
        $this->assertSame($expression, $event->expression);
        $this->assertTrue($event->onOneServer);

        $event->run($this->app);

        $jobs = \array_values(Queue::pushed(SyncAdProductDailySpendJob::class)->all());
        $this->assertCount(1, $jobs);
        $this->assertInstanceOf(SyncAdProductDailySpendJob::class, $jobs[0]);
        $this->assertSame($platform, $jobs[0]->platform);

        return $jobs[0];
    }
}

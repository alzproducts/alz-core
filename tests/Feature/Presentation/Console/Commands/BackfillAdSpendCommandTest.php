<?php

declare(strict_types=1);

namespace Tests\Feature\Presentation\Console\Commands;

use App\Application\AdSpend\Services\ProductSpendClientResolverService;
use App\Application\Contracts\AdSpend\ProductSpendClientInterface;
use App\Application\Conversion\Enums\AdPlatform;
use App\Infrastructure\Jobs\AdSpend\SyncAdProductDailySpendJob;
use App\Presentation\Console\Commands\BackfillAdSpendCommand;
use Illuminate\Support\Facades\Queue;
use Mockery;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(BackfillAdSpendCommand::class)]
final class BackfillAdSpendCommandTest extends TestCase
{
    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->travelTo('2026-03-15 14:30:00');

        $google = Mockery::mock(ProductSpendClientInterface::class);
        $google->shouldReceive('platform')->andReturn(AdPlatform::Google);
        $google->shouldNotReceive('getProductDailySpend');
        $this->app->instance(ProductSpendClientResolverService::class, new ProductSpendClientResolverService([$google]));
    }

    #[Test]
    public function three_months_dispatch_three_jobs_one_per_calendar_month(): void
    {
        $this->artisan('ads:backfill-spend', ['--months' => 3])->assertSuccessful();

        $ranges = Queue::pushed(SyncAdProductDailySpendJob::class)
            ->map(static fn(SyncAdProductDailySpendJob $job): string => $job->platform->value . ' ' . $job->from->format('Y-m-d') . '..' . $job->to->format('Y-m-d'))
            ->values()
            ->all();

        $this->assertSame([
            'google 2026-03-01..2026-03-15',
            'google 2026-02-01..2026-02-28',
            'google 2026-01-01..2026-01-31',
        ], $ranges);
    }

    #[Test]
    public function an_offset_starts_from_the_last_complete_month(): void
    {
        $this->artisan('ads:backfill-spend', ['--months' => 1, '--offset' => 1])->assertSuccessful();

        Queue::assertPushed(
            SyncAdProductDailySpendJob::class,
            static fn(SyncAdProductDailySpendJob $job): bool => $job->from->format('Y-m-d') === '2026-02-01' && $job->to->format('Y-m-d') === '2026-02-28',
        );
    }

    #[Test]
    public function a_dry_run_dispatches_no_jobs_and_shows_the_plan_in_british_dates(): void
    {
        $this->artisan('ads:backfill-spend', ['--months' => 2, '--dry-run' => true])
            ->expectsTable(['#', 'Platform', 'From', 'To'], [
                [1, 'google', '01/03/2026', '15/03/2026'],
                [2, 'google', '01/02/2026', '28/02/2026'],
            ])
            ->assertSuccessful();

        Queue::assertNothingPushed();
    }

    #[Test]
    public function bing_jobs_are_dispatched_per_month_alongside_google_ones(): void
    {
        $google = Mockery::mock(ProductSpendClientInterface::class);
        $google->shouldReceive('platform')->andReturn(AdPlatform::Google);
        $bing = Mockery::mock(ProductSpendClientInterface::class);
        $bing->shouldReceive('platform')->andReturn(AdPlatform::Bing);
        $this->app->instance(ProductSpendClientResolverService::class, new ProductSpendClientResolverService([$google, $bing]));

        $this->artisan('ads:backfill-spend', ['--months' => 2])->assertSuccessful();

        $ranges = Queue::pushed(SyncAdProductDailySpendJob::class)
            ->map(static fn(SyncAdProductDailySpendJob $job): string => $job->platform->value . ' ' . $job->from->format('Y-m-d') . '..' . $job->to->format('Y-m-d'))
            ->values()
            ->all();

        $this->assertSame([
            'google 2026-03-01..2026-03-15',
            'google 2026-02-01..2026-02-28',
            'bing 2026-03-01..2026-03-15',
            'bing 2026-02-01..2026-02-28',
        ], $ranges);
    }

    #[Test]
    public function a_platform_without_credentials_is_refused(): void
    {
        $this->artisan('ads:backfill-spend', ['--platform' => ['bing']])->assertFailed();

        Queue::assertNothingPushed();
    }
}

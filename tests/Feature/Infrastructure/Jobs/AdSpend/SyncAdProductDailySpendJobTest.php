<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Jobs\AdSpend;

use App\Application\AdSpend\Services\ProductSpendClientResolverService;
use App\Application\AdSpend\UseCases\SyncAdProductDailySpendUseCase;
use App\Application\Conversion\Enums\AdPlatform;
use App\Infrastructure\AdSpend\Models\AdProductDailySpendModel;
use App\Infrastructure\GoogleAds\GoogleAdsProductSpendClient;
use App\Infrastructure\GoogleAds\GoogleAdsReportRateLimiter;
use App\Infrastructure\GoogleAds\GoogleAdsTransport;
use App\Infrastructure\Jobs\AdSpend\SyncAdProductDailySpendJob;
use DateTimeImmutable;
use Google\Ads\GoogleAds\V25\Common\Metrics;
use Google\Ads\GoogleAds\V25\Common\Segments;
use Google\Ads\GoogleAds\V25\Resources\Campaign;
use Google\Ads\GoogleAds\V25\Resources\Customer;
use Google\Ads\GoogleAds\V25\Services\GoogleAdsRow;
use Google\ApiCore\PagedListResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Mockery;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Real protobuf rows through the real Google client, use case and repository; only the transport and limiter are doubles.
 */
#[CoversClass(SyncAdProductDailySpendJob::class)]
#[CoversClass(SyncAdProductDailySpendUseCase::class)]
#[CoversClass(GoogleAdsProductSpendClient::class)]
#[Group('bypass-finals')]
final class SyncAdProductDailySpendJobTest extends TestCase
{
    use DatabaseTransactions;

    private const string TABLE = 'marketing.ad_product_daily_spend';

    private const string TIME_ZONE_QUERY = 'SELECT customer.time_zone FROM customer';

    private GoogleAdsTransport&MockInterface $transport;

    /**
     * @var list<array{range: string, storedBefore: int}>
     */
    private array $searches = [];

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->transport = Mockery::mock(GoogleAdsTransport::class);
        $limiter = Mockery::mock(GoogleAdsReportRateLimiter::class);
        $limiter->shouldReceive('acquire');

        $this->app->instance(
            ProductSpendClientResolverService::class,
            new ProductSpendClientResolverService([new GoogleAdsProductSpendClient($this->transport, $limiter)]),
        );
    }

    #[Test]
    public function a_google_row_is_stored_with_its_product_item_id_unchanged_and_cost_in_currency_units(): void
    {
        $this->googleReturns([self::row(111, 'abc-1', '2026-11-03', 2_500_000)]);

        $this->runJob('2026-11-01', '2026-11-30');

        $this->assertDatabaseHas(self::TABLE, [
            'platform' => 'google',
            'date' => '2026-11-03',
            'campaign_id' => 111,
            'product_item_id' => 'abc-1',
            'cost' => '2.50',
            'clicks' => 4,
            'impressions' => 90,
        ]);
    }

    #[Test]
    public function the_query_reads_product_rows_for_one_day_from_the_shopping_view(): void
    {
        $this->transport->shouldReceive('search')->once()->with(self::TIME_ZONE_QUERY)->andReturn(self::paged([self::londonAccount()]));
        $this->transport->shouldReceive('search')->once()
            ->withArgs(static fn(string $query): bool => \str_contains($query, 'FROM shopping_performance_view')
                && \str_contains($query, 'segments.product_item_id')
                && \str_contains($query, "BETWEEN '2026-11-03' AND '2026-11-03'"))
            ->andReturn(self::paged([]));

        $this->runJob('2026-11-03', '2026-11-03');

        $this->assertDatabaseCount(self::TABLE, 0);
    }

    #[Test]
    public function a_range_of_n_days_runs_one_search_per_day(): void
    {
        $this->googleReturns([]);

        $this->runJob('2026-10-30', '2026-11-02');

        $this->assertSame(
            ['2026-10-30..2026-10-30', '2026-10-31..2026-10-31', '2026-11-01..2026-11-01', '2026-11-02..2026-11-02'],
            \array_column($this->searches, 'range'),
        );
    }

    #[Test]
    public function each_days_rows_are_stored_before_the_next_days_search_runs(): void
    {
        $this->googleReturns([
            self::row(111, 'day-1', '2026-11-01', 1_000_000),
            self::row(111, 'day-2', '2026-11-02', 1_000_000),
            self::row(111, 'day-3', '2026-11-03', 1_000_000),
        ]);

        $this->runJob('2026-11-01', '2026-11-03');

        $this->assertSame([0, 1, 2], \array_column($this->searches, 'storedBefore'));
        $this->assertSame(3, $this->googleRowCount());
    }

    #[Test]
    public function re_running_a_range_leaves_one_row_per_key_with_the_second_runs_values(): void
    {
        $this->googleReturns([self::row(111, 'abc-1', '2026-11-03', 2_500_000), self::row(111, 'abc-2', '2026-11-04', 1_000_000)]);
        $this->runJob('2026-11-01', '2026-11-30');

        $this->googleReturns([self::row(111, 'abc-1', '2026-11-03', 1_750_000), self::row(111, 'abc-2', '2026-11-04', 500_000)]);
        $this->runJob('2026-11-01', '2026-11-30');

        $this->assertSame(['1.750000'], $this->storedCosts('abc-1'));
        $this->assertSame(['0.500000'], $this->storedCosts('abc-2'));
        $this->assertSame(2, $this->googleRowCount());
    }

    #[Test]
    public function re_syncing_one_restated_day_overwrites_that_day_and_leaves_other_days_alone(): void
    {
        $this->googleReturns([self::row(111, 'abc-1', '2026-11-03', 2_500_000), self::row(111, 'abc-1', '2026-11-04', 3_000_000)]);
        $this->runJob('2026-11-01', '2026-11-30');

        $this->googleReturns([self::row(111, 'abc-1', '2026-11-03', 1_250_000)]);
        $this->runJob('2026-11-03', '2026-11-03');

        $this->assertSame(['1.250000'], $this->storedCosts('abc-1', date: '2026-11-03'));
        $this->assertSame(['3.000000'], $this->storedCosts('abc-1', date: '2026-11-04'));
    }

    #[Test]
    public function a_rerun_drops_rows_google_no_longer_returns_and_leaves_other_dates_and_platforms_alone(): void
    {
        $this->googleReturns([self::row(111, 'gone-1', '2026-11-03', 1_000_000), self::row(111, 'kept-1', '2026-10-31', 1_000_000)]);
        $this->runJob('2026-10-31', '2026-11-03');
        DB::table(self::TABLE)->insert([
            'platform' => 'bing', 'date' => '2026-11-03', 'campaign_id' => 9, 'product_item_id' => 'gone-1',
            'cost' => '1', 'clicks' => 0, 'impressions' => 0,
        ]);

        $this->googleReturns([]);
        $this->runJob('2026-11-01', '2026-11-30');

        $this->assertSame([], $this->storedCosts('gone-1', 'google'));
        $this->assertSame(['1.000000'], $this->storedCosts('gone-1', 'bing'));
        $this->assertSame(['1.000000'], $this->storedCosts('kept-1'));
    }

    #[Test]
    public function a_product_item_id_that_matches_no_product_or_sku_is_stored(): void
    {
        $this->assertFalse(DB::table('shopwired.products')->where('sku', 'ilike', 'no-such-sku-xyz')->exists());
        $this->googleReturns([self::row(222, 'no-such-sku-xyz', '2026-11-04', 10_000)]);

        $this->runJob('2026-11-01', '2026-11-30');

        $this->assertSame(['0.010000'], $this->storedCosts('no-such-sku-xyz'));
    }

    /**
     * Answers every search with the given rows dated within its range, recording the range and how many google rows were stored when it ran.
     *
     * @param list<GoogleAdsRow> $rows
     */
    private function googleReturns(array $rows): void
    {
        $this->searches = [];
        $this->transport = Mockery::mock(GoogleAdsTransport::class);
        $this->transport->shouldReceive('search')->andReturnUsing(function (string $query) use ($rows): PagedListResponse {
            if ($query === self::TIME_ZONE_QUERY) {
                return self::paged([self::londonAccount()]);
            }

            $this->assertSame(1, \preg_match("/BETWEEN '([0-9-]+)' AND '([0-9-]+)'/", $query, $range));
            $this->searches[] = ['range' => $range[1] . '..' . $range[2], 'storedBefore' => $this->googleRowCount()];

            return self::paged(\array_values(\array_filter(
                $rows,
                static fn(GoogleAdsRow $row): bool => self::dateOf($row) >= $range[1] && self::dateOf($row) <= $range[2],
            )));
        });

        $limiter = Mockery::mock(GoogleAdsReportRateLimiter::class);
        $limiter->shouldReceive('acquire');
        $this->app->instance(
            ProductSpendClientResolverService::class,
            new ProductSpendClientResolverService([new GoogleAdsProductSpendClient($this->transport, $limiter)]),
        );
    }

    private function runJob(string $from, string $to): void
    {
        $this->app->call([new SyncAdProductDailySpendJob(AdPlatform::Google, new DateTimeImmutable($from), new DateTimeImmutable($to)), 'handle']);
    }

    private function googleRowCount(): int
    {
        return DB::table(self::TABLE)->where('platform', 'google')->count();
    }

    /**
     * @return list<string>
     */
    private function storedCosts(string $productItemId, string $platform = 'google', ?string $date = null): array
    {
        /** @var list<string> */
        return AdProductDailySpendModel::query()
            ->where('platform', $platform)
            ->where('product_item_id', $productItemId)
            ->when($date !== null, static fn(Builder $query): Builder => $query->whereDate('date', (string) $date))
            ->pluck('cost')
            ->map(static fn(mixed $cost): string => (string) $cost)
            ->all();
    }

    private static function dateOf(GoogleAdsRow $row): string
    {
        return $row->getSegments()?->getDate() ?? '';
    }

    /**
     * @param list<GoogleAdsRow> $rows
     */
    private static function paged(array $rows): PagedListResponse&MockInterface
    {
        $response = Mockery::mock(PagedListResponse::class);
        $response->shouldReceive('iterateAllElements')->andReturn($rows);

        return $response;
    }

    private static function londonAccount(): GoogleAdsRow
    {
        return new GoogleAdsRow()->setCustomer(new Customer()->setTimeZone('Europe/London'));
    }

    private static function row(int $campaignId, string $productItemId, string $date, int $costMicros): GoogleAdsRow
    {
        $campaign = new Campaign();
        $campaign->setId($campaignId);

        $metrics = new Metrics();
        $metrics->setCostMicros($costMicros);
        $metrics->setClicks(4);
        $metrics->setImpressions(90);

        $segments = new Segments();
        $segments->setDate($date);
        $segments->setProductItemId($productItemId);

        $row = new GoogleAdsRow();
        $row->setCampaign($campaign);
        $row->setMetrics($metrics);
        $row->setSegments($segments);

        return $row;
    }
}

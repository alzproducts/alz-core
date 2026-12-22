<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Jobs\AdSpend;

use App\Application\AdSpend\Services\ProductSpendClientResolverService;
use App\Application\Conversion\Enums\AdPlatform;
use App\Infrastructure\AdSpend\Models\AdProductDailySpendModel;
use App\Infrastructure\BingAds\BingAdsProductSpendClient;
use App\Infrastructure\BingAds\BingAdsReportingTransport;
use App\Infrastructure\BingAds\BingAdsReportRateLimiter;
use App\Infrastructure\BingAds\Transformers\BingAdsProductSpendCsvTransformer;
use App\Infrastructure\Jobs\AdSpend\SyncAdProductDailySpendJob;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Microsoft\MsAds\Rest\Model\ReportingService\ProductDimensionPerformanceReportRequest;
use Mockery;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Real report CSV through the real Bing client, transformer, use case and repository; only the transport and limiter are doubles.
 */
#[CoversClass(SyncAdProductDailySpendJob::class)]
#[CoversClass(BingAdsProductSpendClient::class)]
#[CoversClass(BingAdsProductSpendCsvTransformer::class)]
#[Group('bypass-finals')]
final class SyncBingAdProductDailySpendJobTest extends TestCase
{
    use DatabaseTransactions;

    private const string TABLE = 'marketing.ad_product_daily_spend';

    private const string HEADER = '"TimePeriod","CampaignId","MerchantProductId","Spend","Clicks","Impressions"';

    private BingAdsReportingTransport&MockInterface $transport;

    private BingAdsReportRateLimiter&MockInterface $limiter;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->transport = Mockery::mock(BingAdsReportingTransport::class);
        $this->limiter = Mockery::mock(BingAdsReportRateLimiter::class);

        $this->app->instance(
            ProductSpendClientResolverService::class,
            new ProductSpendClientResolverService([new BingAdsProductSpendClient($this->transport, $this->limiter, '123')]),
        );
    }

    #[Test]
    public function a_bing_row_is_stored_with_its_merchant_product_id_unchanged_and_its_spend_as_cost(): void
    {
        $this->limiter->shouldReceive('acquire')->twice();
        $this->bingReturns(['"2026-11-03","111","ABC-1","1.20","4","90"']);

        $this->runJob('2026-11-01', '2026-11-30');

        $this->assertDatabaseHas(self::TABLE, [
            'platform' => 'bing',
            'date' => '2026-11-03',
            'campaign_id' => 111,
            'product_item_id' => 'ABC-1',
            'cost' => '1.20',
            'clicks' => 4,
            'impressions' => 90,
        ]);
    }

    #[Test]
    public function re_running_a_range_replaces_its_bing_rows_and_leaves_google_rows_alone(): void
    {
        $this->limiter->shouldReceive('acquire');
        $this->bingReturns(['"2026-11-03","111","ABC-1","1.20","4","90"', '"2026-11-03","111","GONE-1","0.50","1","10"']);
        $this->runJob('2026-11-01', '2026-11-30');
        DB::table(self::TABLE)->insert([
            'platform' => 'google', 'date' => '2026-11-03', 'campaign_id' => 9, 'product_item_id' => 'ABC-1',
            'cost' => '3', 'clicks' => 0, 'impressions' => 0,
        ]);

        $this->bingReturns(['"2026-11-03","111","ABC-1","0.95","4","90"']);
        $this->runJob('2026-11-01', '2026-11-30');

        $this->assertSame(['0.950000'], $this->storedCosts('ABC-1'));
        $this->assertSame([], $this->storedCosts('GONE-1'));
        $this->assertSame(['3.000000'], $this->storedCosts('ABC-1', 'google'));
    }

    #[Test]
    public function the_report_asks_for_daily_product_rows_for_the_range_in_uk_time(): void
    {
        $this->limiter->shouldReceive('acquire');
        $this->transport->shouldReceive('submitReport')->once()
            ->withArgs(static function (ProductDimensionPerformanceReportRequest $report): bool {
                $time = $report->getTime();

                return (string) $report->getAggregation() === 'Daily'
                    && $report->getReturnOnlyCompleteData() === false
                    && $time?->getCustomDateRangeStart()?->getDay() === 1
                    && $time->getCustomDateRangeEnd()?->getDay() === 30
                    && (string) $time->getReportTimeZone() === 'GreenwichMeanTimeDublinEdinburghLisbonLondon'
                    && \in_array('MerchantProductId', $report->getColumns() ?? [], true);
            })
            ->andReturn('req-1');
        $this->transport->shouldReceive('awaitReportDownloadUrl')->with('req-1')->andReturn(null);

        $this->runJob('2026-11-01', '2026-11-30');

        $this->assertDatabaseCount(self::TABLE, 0);
    }

    #[Test]
    public function an_empty_report_stores_nothing_and_downloads_nothing(): void
    {
        $this->limiter->shouldReceive('acquire')->once();
        $this->transport->shouldReceive('submitReport')->andReturn('req-1');
        $this->transport->shouldReceive('awaitReportDownloadUrl')->andReturn(null);
        $this->transport->shouldNotReceive('downloadReportCsv');

        $this->runJob('2026-11-01', '2026-11-30');

        $this->assertDatabaseCount(self::TABLE, 0);
    }

    #[Test]
    public function rows_split_across_unrequested_attributes_are_summed_into_one_stored_row(): void
    {
        $this->limiter->shouldReceive('acquire');
        $this->bingReturns(['"2026-11-03","111","ABC-1","1.20","4","90"', '"2026-11-03","111","ABC-1","0.05","1","10"']);

        $this->runJob('2026-11-01', '2026-11-30');

        $this->assertSame(['1.250000'], $this->storedCosts('ABC-1'));
    }

    /**
     * @param list<string> $lines
     */
    private function bingReturns(array $lines): void
    {
        $this->transport->shouldReceive('submitReport')->once()->andReturn('req-1');
        $this->transport->shouldReceive('awaitReportDownloadUrl')->once()->with('req-1')->andReturn('https://download.example/report.zip');
        $this->transport->shouldReceive('downloadReportCsv')->once()->andReturn("\u{FEFF}" . \implode("\r\n", [self::HEADER, ...$lines]) . "\r\n");
    }

    private function runJob(string $from, string $to): void
    {
        $this->app->call([new SyncAdProductDailySpendJob(AdPlatform::Bing, new DateTimeImmutable($from), new DateTimeImmutable($to)), 'handle']);
    }

    /**
     * @return list<string>
     */
    private function storedCosts(string $productItemId, string $platform = 'bing'): array
    {
        /** @var list<string> */
        return AdProductDailySpendModel::query()
            ->where('platform', $platform)
            ->where('product_item_id', $productItemId)
            ->pluck('cost')
            ->map(static fn(mixed $cost): string => (string) $cost)
            ->all();
    }
}

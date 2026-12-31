<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\BingAds;

use App\Domain\AdSpend\Enums\AdSource;
use App\Domain\AdSpend\ValueObjects\CampaignMetrics;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\ValueObjects\DateRange;
use App\Infrastructure\BingAds\BingAdsAccountClient;
use App\Infrastructure\BingAds\BingAdsClient;
use App\Infrastructure\BingAds\BingAdsReportingTransport;
use App\Infrastructure\BingAds\BingAdsReportRateLimiter;
use DateTimeImmutable;
use Microsoft\MsAds\Rest\Model\ReportingService\ReportRequest;
use Mockery;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(BingAdsClient::class)]
#[Group('bypass-finals')]
final class BingAdsClientTest extends TestCase
{
    private BingAdsAccountClient&MockInterface $account;

    private BingAdsReportingTransport&MockInterface $transport;

    private BingAdsReportRateLimiter&MockInterface $limiter;

    private BingAdsClient $client;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->account = Mockery::mock(BingAdsAccountClient::class);
        $this->transport = Mockery::mock(BingAdsReportingTransport::class);
        $this->limiter = Mockery::mock(BingAdsReportRateLimiter::class);
        $this->client = new BingAdsClient($this->account, $this->transport, $this->limiter, '123');
    }

    #[Test]
    public function it_returns_bing_as_ad_source(): void
    {
        $this->assertSame(AdSource::Bing, $this->client->getSource());
    }

    #[Test]
    public function connectivity_fails_when_the_account_read_fails(): void
    {
        $this->account->shouldReceive('requirePounds')->once()->andThrow(new AuthenticationExpiredException('Bing Ads REST'));

        $this->expectException(AuthenticationExpiredException::class);

        $this->client->verifyConnectivity();
    }

    #[Test]
    public function it_returns_campaign_metrics_for_valid_csv(): void
    {
        $this->bingReturns(<<<'CSV'
CampaignId,CampaignName,TimePeriod,Spend,Clicks,Impressions,Conversions
123,Test Campaign,2024-05-10,50.25,100,5000,10.5
CSV);

        $result = $this->client->getCampaignMetricsByDateRange(self::range());

        $this->assertCount(1, $result);
        $this->assertInstanceOf(CampaignMetrics::class, $result[0]);
        $this->assertSame(123, $result[0]->campaignId);
        $this->assertSame('Test Campaign', $result[0]->campaignName);
        $this->assertSame(50.25, $result[0]->costInPounds);
        $this->assertSame(100, $result[0]->clicks);
        $this->assertSame(5000, $result[0]->impressions);
        $this->assertSame(10.5, $result[0]->conversions);
        $this->assertSame('2024-05-10', $result[0]->date);
    }

    #[Test]
    public function a_report_without_rows_gives_no_campaign_metrics(): void
    {
        $this->limiter->shouldReceive('acquire')->once();
        $this->transport->shouldReceive('submitReport')->once()->andReturn('req-1');
        $this->transport->shouldReceive('awaitReportDownloadUrl')->once()->with('req-1')->andReturn(null);
        $this->transport->shouldNotReceive('downloadReportCsv');

        $this->assertSame([], $this->client->getCampaignMetricsByDateRange(self::range()));
    }

    /**
     * The expected fields are those the SOAP request held; the fields it left null are absent.
     */
    #[Test]
    public function the_campaign_report_request_is_the_one_sent_before(): void
    {
        $sent = null;
        $this->limiter->shouldReceive('acquire');
        $this->transport->shouldReceive('submitReport')->once()
            ->andReturnUsing(static function (ReportRequest $report) use (&$sent): string {
                $sent = \json_encode($report, \JSON_THROW_ON_ERROR);

                return 'req-1';
            });
        $this->transport->shouldReceive('awaitReportDownloadUrl')->andReturn(null);

        $this->client->getCampaignMetricsByDateRange(self::range());

        $this->assertIsString($sent);
        $this->assertJsonStringEqualsJsonString(<<<'JSON'
            {
                "Type": "CampaignPerformanceReportRequest",
                "Format": "Csv",
                "ReportName": "Campaign Performance Report",
                "ReturnOnlyCompleteData": true,
                "Aggregation": "Daily",
                "Columns": ["CampaignId", "CampaignName", "TimePeriod", "Spend", "Clicks", "Impressions", "Conversions"],
                "Scope": {"AccountIds": ["123"]},
                "Time": {
                    "CustomDateRangeStart": {"Day": 9, "Month": 5, "Year": 2024},
                    "CustomDateRangeEnd": {"Day": 10, "Month": 5, "Year": 2024}
                }
            }
            JSON, $sent);
    }

    #[Test]
    public function a_campaign_report_waits_for_the_shared_report_limit(): void
    {
        $calls = [];
        $record = static function (string $call, ?string $result = null) use (&$calls): callable {
            return static function () use (&$calls, $call, $result): ?string {
                $calls[] = $call;

                return $result;
            };
        };
        $this->limiter->shouldReceive('acquire')->andReturnUsing($record('slot'));
        $this->transport->shouldReceive('submitReport')->andReturnUsing($record('request', 'req-1'));
        $this->transport->shouldReceive('awaitReportDownloadUrl')->andReturn('https://reports.example/1');
        $this->transport->shouldReceive('downloadReportCsv')->andReturnUsing($record('download', ''));

        $this->client->getCampaignMetricsByDateRange(self::range());

        $this->assertSame(['slot', 'request', 'slot', 'download'], $calls);
    }

    #[Test]
    public function an_unparseable_report_throws_the_domain_invalid_api_response_exception(): void
    {
        $this->bingReturns('CampaignId,CampaignName');

        $this->expectException(InvalidApiResponseException::class);

        $this->client->getCampaignMetricsByDateRange(self::range());
    }

    private function bingReturns(string $csv): void
    {
        $this->limiter->shouldReceive('acquire');
        $this->transport->shouldReceive('submitReport')->andReturn('req-1');
        $this->transport->shouldReceive('awaitReportDownloadUrl')->with('req-1')->andReturn('https://reports.example/1');
        $this->transport->shouldReceive('downloadReportCsv')->with('https://reports.example/1')->andReturn($csv);
    }

    private static function range(): DateRange
    {
        return new DateRange(new DateTimeImmutable('2024-05-09'), new DateTimeImmutable('2024-05-10'));
    }
}

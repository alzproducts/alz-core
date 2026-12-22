<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\BingAds;

use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\ValueObjects\DateRange;
use App\Infrastructure\BingAds\BingAdsProductSpendClient;
use App\Infrastructure\BingAds\BingAdsReportingTransport;
use App\Infrastructure\BingAds\BingAdsReportRateLimiter;
use App\Infrastructure\BingAds\Exceptions\InvalidBingAdsResponseException;
use DateTimeImmutable;
use Mockery;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(BingAdsProductSpendClient::class)]
#[Group('bypass-finals')]
final class BingAdsProductSpendClientTest extends TestCase
{
    private BingAdsReportingTransport&MockInterface $transport;

    private BingAdsProductSpendClient $client;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->transport = Mockery::mock(BingAdsReportingTransport::class);
        $limiter = Mockery::mock(BingAdsReportRateLimiter::class);
        $limiter->shouldReceive('acquire');

        $this->client = new BingAdsProductSpendClient($this->transport, $limiter, '123');
    }

    #[Test]
    public function an_unparseable_report_throws_the_domain_invalid_api_response_exception(): void
    {
        $this->transport->shouldReceive('submitReport')->andReturn('req-1');
        $this->transport->shouldReceive('awaitReportDownloadUrl')->with('req-1')->andReturn('https://reports.example/1');
        $this->transport->shouldReceive('downloadReportCsv')->with('https://reports.example/1')
            ->andReturn("\"TimePeriod\",\"CampaignId\"\n\"2026-11-03\",\"111\"");

        try {
            $this->client->getProductDailySpend(new DateRange(new DateTimeImmutable('2026-11-01'), new DateTimeImmutable('2026-11-30')));
            self::fail('Expected InvalidApiResponseException');
        } catch (InvalidApiResponseException $e) {
            self::assertSame('Bing Ads', $e->serviceName);
            self::assertStringContainsString('missing required column', $e->detail);
            self::assertInstanceOf(InvalidBingAdsResponseException::class, $e->getPrevious());
        }
    }
}

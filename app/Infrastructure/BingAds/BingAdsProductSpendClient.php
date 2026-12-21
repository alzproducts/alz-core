<?php

declare(strict_types=1);

namespace App\Infrastructure\BingAds;

use App\Application\AdSpend\DTOs\ProductDailySpendDTO;
use App\Application\Contracts\AdSpend\ProductSpendClientInterface;
use App\Application\Conversion\Enums\AdPlatform;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\ValueObjects\DateRange;
use App\Infrastructure\BingAds\Exceptions\InvalidBingAdsResponseException;
use App\Infrastructure\BingAds\Transformers\BingAdsProductSpendCsvTransformer;
use DateTimeImmutable;
use Microsoft\MsAds\Rest\Model\ReportingService\AccountThroughAdGroupReportScope;
use Microsoft\MsAds\Rest\Model\ReportingService\Date;
use Microsoft\MsAds\Rest\Model\ReportingService\ProductDimensionPerformanceReportRequest;
use Microsoft\MsAds\Rest\Model\ReportingService\ReportAggregation;
use Microsoft\MsAds\Rest\Model\ReportingService\ReportFormat;
use Microsoft\MsAds\Rest\Model\ReportingService\ReportTime;
use Microsoft\MsAds\Rest\Model\ReportingService\ReportTimeZone;
use Override;

/**
 * Pulls Microsoft Shopping spend per merchant product id per campaign per day from the product dimension performance report.
 */
final readonly class BingAdsProductSpendClient implements ProductSpendClientInterface
{
    public function __construct(
        private BingAdsReportingTransport $transport,
        private BingAdsReportRateLimiter $rateLimiter,
        private string $accountId,
    ) {}

    #[Override]
    public function platform(): AdPlatform
    {
        return AdPlatform::Bing;
    }

    /**
     * A month: one report download, a month of rows is small, and each report costs a submit and a poll.
     */
    #[Override]
    public function fetchWindowDays(): int
    {
        return 31;
    }

    /**
     * Fixed by the ReportTimeZone every report request sends, whatever the account's own time zone.
     */
    #[Override]
    public function reportTimeZone(): string
    {
        return 'Europe/London';
    }

    /**
     * @return list<ProductDailySpendDTO>
     *
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     */
    #[Override]
    public function getProductDailySpend(DateRange $range): array
    {
        $this->rateLimiter->acquire();
        $requestId = $this->transport->submitReport($this->reportRequest($range));

        $url = $this->transport->awaitReportDownloadUrl($requestId);
        if ($url === null) {
            return [];
        }

        $this->rateLimiter->acquire();

        $csv = $this->transport->downloadReportCsv($url);

        try {
            return BingAdsProductSpendCsvTransformer::toProductDailySpend($csv);
        } catch (InvalidBingAdsResponseException $e) {
            throw new InvalidApiResponseException('Bing Ads', $e->summary(), $e);
        }
    }

    /**
     * Partial data is accepted: the nightly refresh re-pulls recent days until Microsoft finalises them.
     */
    private function reportRequest(DateRange $range): ProductDimensionPerformanceReportRequest
    {
        return new ProductDimensionPerformanceReportRequest([
            'ReportName' => 'Product Daily Spend',
            'Format' => new ReportFormat(ReportFormat::CSV),
            'ReturnOnlyCompleteData' => false,
            'ExcludeReportHeader' => true,
            'ExcludeReportFooter' => true,
            'Aggregation' => new ReportAggregation(ReportAggregation::DAILY),
            'Scope' => new AccountThroughAdGroupReportScope(['AccountIds' => [$this->accountId]]),
            'Time' => new ReportTime([
                'CustomDateRangeStart' => self::reportDate($range->from),
                'CustomDateRangeEnd' => self::reportDate($range->to),
                'ReportTimeZone' => new ReportTimeZone(ReportTimeZone::GREENWICH_MEAN_TIME_DUBLIN_EDINBURGH_LISBON_LONDON),
            ]),
            'Columns' => BingAdsProductSpendCsvTransformer::COLUMNS,
        ]);
    }

    private static function reportDate(DateTimeImmutable $date): Date
    {
        return new Date([
            'Year' => (int) $date->format('Y'),
            'Month' => (int) $date->format('n'),
            'Day' => (int) $date->format('j'),
        ]);
    }
}

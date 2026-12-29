<?php

declare(strict_types=1);

namespace App\Infrastructure\BingAds;

use App\Application\Contracts\BingAdsClientInterface;
use App\Domain\AdSpend\Enums\AdSource;
use App\Domain\AdSpend\ValueObjects\CampaignMetrics;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\UnexpectedApiResultException;
use App\Domain\ValueObjects\DateRange;
use App\Infrastructure\BingAds\Exceptions\InvalidBingAdsResponseException;
use App\Infrastructure\BingAds\Transformers\BingAdsCsvTransformer;
use DateTimeImmutable;
use Microsoft\MsAds\Rest\Model\ReportingService\AccountThroughCampaignReportScope;
use Microsoft\MsAds\Rest\Model\ReportingService\CampaignPerformanceReportRequest;
use Microsoft\MsAds\Rest\Model\ReportingService\Date;
use Microsoft\MsAds\Rest\Model\ReportingService\ReportAggregation;
use Microsoft\MsAds\Rest\Model\ReportingService\ReportFormat;
use Microsoft\MsAds\Rest\Model\ReportingService\ReportTime;

final readonly class BingAdsClient implements BingAdsClientInterface
{
    public function __construct(
        private BingAdsAccountClient $account,
        private BingAdsReportingTransport $transport,
        private BingAdsReportRateLimiter $rateLimiter,
        private string $accountId,
    ) {}

    public function getSource(): AdSource
    {
        return AdSource::Bing;
    }

    /**
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws UnexpectedApiResultException
     */
    public function verifyConnectivity(): void
    {
        $this->account->requirePounds();
    }

    /**
     * @return list<CampaignMetrics>
     *
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     */
    public function getCampaignMetricsByDateRange(DateRange $range): array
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
            return BingAdsCsvTransformer::toCampaignMetrics($csv);
        } catch (InvalidBingAdsResponseException $e) {
            throw new InvalidApiResponseException('Bing Ads', $e->summary(), $e);
        }
    }

    private function reportRequest(DateRange $range): CampaignPerformanceReportRequest
    {
        return new CampaignPerformanceReportRequest([
            'ReportName' => 'Campaign Performance Report',
            'Format' => new ReportFormat(ReportFormat::CSV),
            'ReturnOnlyCompleteData' => true,
            'Aggregation' => new ReportAggregation(ReportAggregation::DAILY),
            'Scope' => new AccountThroughCampaignReportScope(['AccountIds' => [$this->accountId]]),
            'Time' => new ReportTime([
                'CustomDateRangeStart' => self::reportDate($range->from),
                'CustomDateRangeEnd' => self::reportDate($range->to),
            ]),
            'Columns' => BingAdsCsvTransformer::COLUMNS,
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

<?php

declare(strict_types=1);

namespace App\Infrastructure\BingAds;

use App\Application\Contracts\BingAdsClientInterface;
use App\Domain\AdSpend\Enums\AdSource;
use App\Domain\AdSpend\ValueObjects\CampaignMetrics;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\ValueObjects\DateRange;
use App\Infrastructure\BingAds\Transformers\BingAdsCsvTransformer;

final readonly class BingAdsClient implements BingAdsClientInterface
{
    public function __construct(
        private BingAdsTransport $transport,
    ) {}

    public function getSource(): AdSource
    {
        return AdSource::Bing;
    }

    /**
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     */
    public function verifyConnectivity(): void
    {
        $this->transport->getAccount();
    }

    /**
     * @return list<CampaignMetrics>
     *
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     */
    public function getCampaignMetricsByDateRange(DateRange $range): array
    {
        $csv = $this->transport->getCampaignPerformanceReportCsv($range);

        if ($csv === null) {
            return [];
        }

        try {
            return BingAdsCsvTransformer::toCampaignMetrics($csv);
        } catch (Exceptions\InvalidBingAdsResponseException $e) {
            throw new InvalidApiResponseException('Bing Ads', $e->summary(), $e);
        }
    }
}

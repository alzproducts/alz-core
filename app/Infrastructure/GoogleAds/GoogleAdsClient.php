<?php

declare(strict_types=1);

namespace App\Infrastructure\GoogleAds;

use App\Application\Contracts\GoogleAdsClientInterface;
use App\Domain\AdSpend\Enums\AdSource;
use App\Domain\AdSpend\ValueObjects\Campaign;
use App\Domain\AdSpend\ValueObjects\CampaignMetrics;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\ValueObjects\DateRange;
use App\Infrastructure\GoogleAds\Exceptions\InvalidGoogleAdsResponseException;
use App\Infrastructure\GoogleAds\Transformers\CampaignRowTransformer;
use App\Infrastructure\GoogleAds\Transformers\GoogleAdsRowTransformer;
use Google\Ads\GoogleAds\V25\Services\GoogleAdsRow;
use Google\ApiCore\PagedListResponse;
use Google\ApiCore\ValidationException;
use Illuminate\Support\Facades\Log;

final readonly class GoogleAdsClient implements GoogleAdsClientInterface
{
    public function __construct(
        private GoogleAdsTransport $transport,
    ) {}

    public function getSource(): AdSource
    {
        return AdSource::Google;
    }

    /**
     * @throws ExternalServiceUnavailableException
     * @throws AuthenticationExpiredException
     */
    public function verifyConnectivity(): void
    {
        $query = <<<'GAQL'
            SELECT campaign.id
            FROM campaign
            LIMIT 1
            GAQL;

        $this->transport->search($query);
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
        $fromDate = $range->from->format('Y-m-d');
        $toDate = $range->to->format('Y-m-d');

        $query = <<<GAQL
            SELECT campaign.id,
                   campaign.name,
                   metrics.cost_micros,
                   metrics.clicks,
                   metrics.impressions,
                   metrics.conversions,
                   segments.date
            FROM campaign
            WHERE segments.date BETWEEN '{$fromDate}' AND '{$toDate}'
            GAQL;

        $response = $this->transport->search($query);

        try {
            return $this->transformRows($response, GoogleAdsRowTransformer::toCampaignMetrics(...));
        } catch (InvalidGoogleAdsResponseException $e) {
            throw new InvalidApiResponseException('Google Ads', $e->summary(), $e);
        }
    }

    /**
     * @return list<Campaign>
     *
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     */
    public function getCampaignsIncludingRemoved(): array
    {
        $query = <<<GAQL
            SELECT campaign.id,
                   campaign.name,
                   campaign.status
            FROM campaign
            ORDER BY campaign.id
            GAQL;

        $response = $this->transport->search($query);

        try {
            return $this->transformRows($response, CampaignRowTransformer::toCampaign(...));
        } catch (InvalidGoogleAdsResponseException $e) {
            throw new InvalidApiResponseException('Google Ads', $e->summary(), $e);
        }
    }

    /**
     * @template T
     *
     * @param callable(GoogleAdsRow): T $transformer
     * @param-immediately-invoked-callable           $transformer
     *
     * @return list<T>
     *
     * @throws ExternalServiceUnavailableException
     */
    private function transformRows(PagedListResponse $response, callable $transformer): array
    {
        try {
            $results = [];
            foreach ($response->iterateAllElements() as $item) {
                /** @var GoogleAdsRow $row */
                $row = $item;
                $results[] = $transformer($row);
            }

            return $results;
        } catch (ValidationException $e) {
            Log::error('Google Ads response iteration failed', [
                'error' => $e->getMessage(),
            ]);

            throw new ExternalServiceUnavailableException('Google Ads', previous: $e);
        }
    }
}

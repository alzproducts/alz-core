<?php

declare(strict_types=1);

namespace App\Infrastructure\GoogleAds;

use App\Application\AdSpend\DTOs\ProductDailySpendDTO;
use App\Application\Contracts\AdSpend\ProductSpendClientInterface;
use App\Application\Conversion\Enums\AdPlatform;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\ValueObjects\DateRange;
use App\Infrastructure\GoogleAds\Exceptions\InvalidGoogleAdsResponseException;
use App\Infrastructure\GoogleAds\Transformers\ProductSpendRowTransformer;
use Google\Ads\GoogleAds\V25\Services\GoogleAdsRow;
use Google\ApiCore\PagedListResponse;
use Google\ApiCore\ValidationException;
use Override;

/**
 * Pulls Shopping spend per advertised product item per campaign per day. Spend without a product segment (Search) is not in this view.
 */
final readonly class GoogleAdsProductSpendClient implements ProductSpendClientInterface
{
    public function __construct(
        private GoogleAdsTransport $transport,
        private GoogleAdsReportRateLimiter $rateLimiter,
    ) {}

    #[Override]
    public function platform(): AdPlatform
    {
        return AdPlatform::Google;
    }

    /**
     * One day: each decoded row costs about 145 KB under the pure-PHP protobuf runtime, and a search page holds up to 10,000 rows.
     */
    #[Override]
    public function fetchWindowDays(): int
    {
        return 1;
    }

    /**
     * Google dates segments.date in the ad account's own time zone, and no query can ask for another.
     * One single-row lookup per sync, so it takes no report slot: a 10-day refresh fits the limiter's one-minute window.
     *
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     */
    #[Override]
    public function reportTimeZone(): string
    {
        $response = $this->transport->search('SELECT customer.time_zone FROM customer');

        try {
            foreach ($response->iterateAllElements() as $item) {
                /** @var GoogleAdsRow $row */
                $row = $item;
                $timeZone = $row->getCustomer()?->getTimeZone() ?? '';

                if ($timeZone !== '') {
                    return $timeZone;
                }
            }
        } catch (ValidationException $e) {
            throw new ExternalServiceUnavailableException('Google Ads', previous: $e);
        }

        throw new InvalidApiResponseException('Google Ads', 'customer.time_zone: missing required field');
    }

    /**
     * @return list<ProductDailySpendDTO>
     *
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     */
    #[Override]
    public function getProductDailySpend(DateRange $range): array
    {
        $this->rateLimiter->acquire();

        return $this->transformRows($this->transport->search(self::query($range)));
    }

    private static function query(DateRange $range): string
    {
        $fromDate = $range->from->format('Y-m-d');
        $toDate = $range->to->format('Y-m-d');

        return <<<GAQL
            SELECT segments.date,
                   campaign.id,
                   segments.product_item_id,
                   metrics.cost_micros,
                   metrics.clicks,
                   metrics.impressions
            FROM shopping_performance_view
            WHERE segments.date BETWEEN '{$fromDate}' AND '{$toDate}'
            GAQL;
    }

    /**
     * @return list<ProductDailySpendDTO>
     *
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     */
    private function transformRows(PagedListResponse $response): array
    {
        try {
            $rows = [];
            foreach ($response->iterateAllElements() as $item) {
                /** @var GoogleAdsRow $row */
                $row = $item;
                $rows[] = ProductSpendRowTransformer::toProductDailySpend($row);
            }

            return $rows;
        } catch (InvalidGoogleAdsResponseException $e) {
            throw new InvalidApiResponseException('Google Ads', $e->summary(), $e);
        } catch (ValidationException $e) {
            throw new ExternalServiceUnavailableException('Google Ads', previous: $e);
        }
    }
}

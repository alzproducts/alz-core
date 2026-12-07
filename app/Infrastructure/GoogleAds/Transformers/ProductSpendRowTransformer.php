<?php

declare(strict_types=1);

namespace App\Infrastructure\GoogleAds\Transformers;

use App\Application\AdSpend\DTOs\ProductDailySpendDTO;
use App\Infrastructure\GoogleAds\Exceptions\InvalidGoogleAdsResponseException;
use Google\Ads\GoogleAds\V25\Services\GoogleAdsRow;

final class ProductSpendRowTransformer
{
    private const int MICROS_PER_UNIT = 1_000_000;

    /**
     * @throws InvalidGoogleAdsResponseException
     */
    public static function toProductDailySpend(GoogleAdsRow $row): ProductDailySpendDTO
    {
        $campaign = $row->getCampaign() ?? throw InvalidGoogleAdsResponseException::missingField('campaign', 'row.campaign');
        $metrics = $row->getMetrics() ?? throw InvalidGoogleAdsResponseException::missingField('metrics', 'row.metrics');
        $segments = $row->getSegments() ?? throw InvalidGoogleAdsResponseException::missingField('segments', 'row.segments');

        return new ProductDailySpendDTO(
            date: $segments->getDate(),
            campaignId: (int) $campaign->getId(),
            productItemId: $segments->getProductItemId(),
            cost: self::microsToDecimal((int) $metrics->getCostMicros()),
            clicks: (int) $metrics->getClicks(),
            impressions: (int) $metrics->getImpressions(),
        );
    }

    /**
     * @throws InvalidGoogleAdsResponseException
     */
    private static function microsToDecimal(int $micros): string
    {
        if ($micros < 0) {
            throw InvalidGoogleAdsResponseException::invalidValue('metrics.cost_micros', 'Cost cannot be negative');
        }

        return \sprintf('%d.%06d', \intdiv($micros, self::MICROS_PER_UNIT), $micros % self::MICROS_PER_UNIT);
    }
}

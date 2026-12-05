<?php

declare(strict_types=1);

namespace App\Infrastructure\GoogleAds\Transformers;

use App\Domain\AdSpend\ValueObjects\CampaignMetrics;
use App\Infrastructure\GoogleAds\Exceptions\InvalidGoogleAdsResponseException;
use Google\Ads\GoogleAds\V25\Common\Metrics;
use Google\Ads\GoogleAds\V25\Common\Segments;
use Google\Ads\GoogleAds\V25\Resources\Campaign;
use Google\Ads\GoogleAds\V25\Services\GoogleAdsRow;

final class GoogleAdsRowTransformer
{
    /**
     * @throws InvalidGoogleAdsResponseException
     */
    public static function toCampaignMetrics(GoogleAdsRow $row): CampaignMetrics
    {
        [$campaign, $metrics, $segments] = self::validateNestedObjects($row);

        return new CampaignMetrics(
            campaignId: self::validateIntField($campaign->getId(), 'campaign.id'),
            campaignName: self::validateStringField($campaign->getName(), 'campaign.name'),
            date: self::validateStringField($segments->getDate(), 'segments.date'),
            costInPounds: self::validateIntField($metrics->getCostMicros(), 'metrics.cost_micros') / 1_000_000,
            clicks: self::validateIntField($metrics->getClicks(), 'metrics.clicks'),
            impressions: self::validateIntField($metrics->getImpressions(), 'metrics.impressions'),
            conversions: self::validateFloatField($metrics->getConversions(), 'metrics.conversions'),
        );
    }

    /**
     * @return array{0: Campaign, 1: Metrics, 2: Segments}
     *
     * @throws InvalidGoogleAdsResponseException
     */
    private static function validateNestedObjects(GoogleAdsRow $row): array
    {
        $campaign = $row->getCampaign();
        if ($campaign === null) {
            throw InvalidGoogleAdsResponseException::missingField('campaign', 'row.campaign');
        }

        $metrics = $row->getMetrics();
        if ($metrics === null) {
            throw InvalidGoogleAdsResponseException::missingField('metrics', 'row.metrics');
        }

        $segments = $row->getSegments();
        if ($segments === null) {
            throw InvalidGoogleAdsResponseException::missingField('segments', 'row.segments');
        }

        return [$campaign, $metrics, $segments];
    }

    /**
     * @throws InvalidGoogleAdsResponseException
     */
    private static function validateStringField(mixed $value, string $field): string
    {
        if ($value === null) {
            throw InvalidGoogleAdsResponseException::missingField($field, $field);
        }

        if (!\is_string($value)) {
            throw InvalidGoogleAdsResponseException::invalidValue($field, 'Expected string, got ' . \get_debug_type($value));
        }

        return $value;
    }

    /**
     * @throws InvalidGoogleAdsResponseException
     */
    private static function validateIntField(mixed $value, string $field): int
    {
        if ($value === null) {
            throw InvalidGoogleAdsResponseException::missingField($field, $field);
        }

        if (!\is_int($value) && !\is_string($value)) {
            throw InvalidGoogleAdsResponseException::invalidValue($field, 'Expected int|string, got ' . \get_debug_type($value));
        }

        return (int) $value;
    }

    /**
     * @throws InvalidGoogleAdsResponseException
     */
    private static function validateFloatField(mixed $value, string $field): float
    {
        if ($value === null) {
            throw InvalidGoogleAdsResponseException::missingField($field, $field);
        }

        if (!\is_float($value) && !\is_string($value)) {
            throw InvalidGoogleAdsResponseException::invalidValue($field, 'Expected float|string, got ' . \get_debug_type($value));
        }

        return (float) $value;
    }
}

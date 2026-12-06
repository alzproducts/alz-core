<?php

declare(strict_types=1);

namespace App\Infrastructure\GoogleAds\Transformers;

use App\Domain\AdSpend\ValueObjects\Campaign;
use App\Infrastructure\GoogleAds\Exceptions\InvalidGoogleAdsResponseException;
use Google\Ads\GoogleAds\V25\Services\GoogleAdsRow;

final class CampaignRowTransformer
{
    /**
     * @throws InvalidGoogleAdsResponseException
     */
    public static function toCampaign(GoogleAdsRow $row): Campaign
    {
        $campaign = $row->getCampaign();
        if ($campaign === null) {
            throw InvalidGoogleAdsResponseException::missingField('campaign', 'row.campaign');
        }

        $campaignId = $campaign->getId();
        $campaignName = $campaign->getName();
        $status = $campaign->getStatus();

        $statusString = self::getStatusString($status);

        return new Campaign(
            id: (int) $campaignId,
            name: $campaignName,
            status: $statusString,
        );
    }

    /**
     * @throws InvalidGoogleAdsResponseException
     */
    private static function getStatusString(int $enumValue): string
    {
        return match ($enumValue) {
            0 => 'UNSPECIFIED',
            1 => 'UNKNOWN',
            2 => 'ENABLED',
            3 => 'PAUSED',
            4 => 'REMOVED',
            default => throw InvalidGoogleAdsResponseException::invalidValue(
                'campaign.status',
                "Unknown campaign status enum value: {$enumValue}",
            ),
        };
    }
}

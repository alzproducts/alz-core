<?php

declare(strict_types=1);

namespace App\Infrastructure\Mixpanel\DTOs;

use App\Domain\AdSpend\Enums\AdSource;
use App\Domain\AdSpend\ValueObjects\CampaignMetrics;
use App\Infrastructure\Mixpanel\MixpanelConfig;
use Webmozart\Assert\Assert;

final readonly class MixpanelAdSpendEventDTO
{
    public function __construct(
        public string $insertId,
        public int $timestamp,
        public string $source,
        public int $campaignId,
        public string $campaignName,
        public float $cost,
        public int $clicks,
        public int $impressions,
        public float $conversions,
        public string $utmSource,
        public string $utmMedium,
        public string $utmCampaign,
    ) {
        Assert::notEmpty($insertId, 'Insert ID cannot be empty');
        Assert::lessThanEq(\mb_strlen($insertId), MixpanelConfig::MAX_INSERT_ID_LENGTH, 'Insert ID must be ≤' . MixpanelConfig::MAX_INSERT_ID_LENGTH . ' characters');
        Assert::greaterThan($timestamp, 0, 'Timestamp must be positive Unix time');
        Assert::notEmpty($source, 'Source cannot be empty');
    }

    public static function fromCampaignMetrics(CampaignMetrics $campaign, AdSource $source): self
    {
        return new self(
            insertId: self::generateInsertId($campaign, $source),
            timestamp: (int) \strtotime($campaign->date . ' UTC'),
            source: $source->value,
            campaignId: $campaign->campaignId,
            campaignName: $campaign->campaignName,
            cost: $campaign->costInPounds,
            clicks: $campaign->clicks,
            impressions: $campaign->impressions,
            conversions: $campaign->conversions,
            utmSource: $source->utmSource(),
            utmMedium: 'cpc',
            utmCampaign: $campaign->campaignName,
        );
    }

    /**
     * @return array{event: string, properties: array<string, mixed>}
     */
    public function toMixpanelFormat(): array
    {
        return [
            'event' => 'Ad Data',
            'properties' => [
                'time' => $this->timestamp,
                'distinct_id' => '',
                '$insert_id' => $this->insertId,
                'source' => $this->source,
                'campaign_id' => $this->campaignId,
                'campaign_name' => $this->campaignName,
                'cost' => $this->cost,
                'clicks' => $this->clicks,
                'impressions' => $this->impressions,
                'conversions' => $this->conversions,
                'utm_source' => $this->utmSource,
                'utm_medium' => $this->utmMedium,
                'utm_campaign' => $this->utmCampaign,
            ],
        ];
    }

    private static function generateInsertId(CampaignMetrics $campaign, AdSource $source): string
    {
        $prefix = $source->prefix();
        $raw = "{$prefix}-{$campaign->date}-{$campaign->campaignId}";

        if (\mb_strlen($raw) > MixpanelConfig::MAX_INSERT_ID_LENGTH) {
            return \mb_substr(\hash('sha256', $raw), 0, 32);
        }

        return $raw;
    }
}

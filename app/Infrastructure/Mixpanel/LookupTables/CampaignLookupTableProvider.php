<?php

declare(strict_types=1);

namespace App\Infrastructure\Mixpanel\LookupTables;

use App\Application\Contracts\GoogleAdsClientInterface;
use App\Application\Contracts\LookupTableProviderInterface;
use App\Domain\AdSpend\ValueObjects\Campaign;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;

final readonly class CampaignLookupTableProvider implements LookupTableProviderInterface
{
    public function __construct(
        private GoogleAdsClientInterface $googleAdsClient,
    ) {}

    public function getTableKey(): string
    {
        return 'utm_campaigns';
    }

    public function getSourceName(): string
    {
        return 'Google Ads';
    }

    /**
     * @return array{string, string, string}
     */
    public function getHeaders(): array
    {
        return ['utm_campaign', 'campaign_name', 'campaign_status'];
    }

    /**
     * @return array<int, array<int, string>>
     *
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     */
    public function fetchRows(): array
    {
        $campaigns = $this->googleAdsClient->getCampaignsIncludingRemoved();

        return \array_map(
            static fn(Campaign $campaign): array => [
                (string) $campaign->id,
                $campaign->name,
                $campaign->status,
            ],
            $campaigns,
        );
    }
}

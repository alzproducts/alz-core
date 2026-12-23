<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\Enums;

use App\Application\Conversion\Enums\AdPlatform;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\PermanentApiFailure;

enum Vendor: string
{
    case Shopwired = 'shopwired';
    case Linnworks = 'linnworks';
    case HelpScout = 'helpscout';
    case Mixpanel = 'mixpanel';
    case ReviewsIo = 'reviewsio';
    case GoogleAds = 'google-ads';
    case BingAds = 'bing-ads';

    public static function forAdPlatform(AdPlatform $platform): self
    {
        return match ($platform) {
            AdPlatform::Google => self::GoogleAds,
            AdPlatform::Bing => self::BingAds,
        };
    }

    public function caused(ExternalServiceUnavailableException $failure): bool
    {
        return ! $failure->refusedByOwnLimiter
            && ! $failure->getPrevious() instanceof PermanentApiFailure
            && \in_array($failure->serviceName, $this->serviceNames(), true);
    }

    /**
     * @return non-empty-list<string>
     */
    public function serviceNames(): array
    {
        return match ($this) {
            self::Shopwired => ['Shopwired'],
            self::Linnworks => ['Linnworks'],
            self::HelpScout => ['HelpScout'],
            self::Mixpanel => ['Mixpanel'],
            self::ReviewsIo => ['Reviews.io'],
            self::GoogleAds => ['Google Ads'],
            self::BingAds => ['Bing Ads', 'Bing Ads REST'],
        };
    }
}

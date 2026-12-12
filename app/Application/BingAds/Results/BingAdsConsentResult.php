<?php

declare(strict_types=1);

namespace App\Application\BingAds\Results;

final readonly class BingAdsConsentResult
{
    public function __construct(
        public string $url,
        public string $redirectUri,
    ) {}
}

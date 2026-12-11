<?php

declare(strict_types=1);

namespace App\Domain\BingAds\ValueObjects;

use App\Domain\Access\ValueObjects\ApiKeyToken;

/**
 * The refresh token Microsoft last issued, with the hash of the env refresh token its chain started from.
 */
final readonly class BingAdsConnection
{
    public function __construct(
        public ApiKeyToken $refreshToken,
        public string $seedTokenHash,
    ) {}
}

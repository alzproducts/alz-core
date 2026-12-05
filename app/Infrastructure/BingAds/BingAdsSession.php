<?php

declare(strict_types=1);

namespace App\Infrastructure\BingAds;

use DateTimeImmutable;
use InvalidArgumentException;

final readonly class BingAdsSession
{
    /**
     * @throws InvalidArgumentException
     */
    public function __construct(
        public string $accessToken,
        public DateTimeImmutable $expiresAt,
    ) {
        if ($accessToken === '') {
            throw new InvalidArgumentException('Access token cannot be empty');
        }
    }

    public function isExpired(): bool
    {
        return new DateTimeImmutable() >= $this->expiresAt;
    }
}

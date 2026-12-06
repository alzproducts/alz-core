<?php

declare(strict_types=1);

namespace App\Domain\QuickBooks\ValueObjects;

use App\Domain\Access\ValueObjects\ApiKeyToken;
use DateTimeImmutable;

final readonly class QuickBooksConnection
{
    public function __construct(
        public ApiKeyToken $refreshToken,
        public DateTimeImmutable $refreshTokenExpiresAt,
        public ?DateTimeImmutable $refreshTokenHardExpiresAt,
    ) {}
}

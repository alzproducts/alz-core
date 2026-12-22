<?php

declare(strict_types=1);

namespace App\Application\QuickBooks\Results;

use App\Domain\Access\ValueObjects\ApiKeyToken;
use DateTimeImmutable;

final readonly class QuickBooksConnectionDTO
{
    public function __construct(
        public ApiKeyToken $refreshToken,
        public DateTimeImmutable $refreshTokenExpiresAt,
        public ?DateTimeImmutable $refreshTokenHardExpiresAt,
    ) {}
}

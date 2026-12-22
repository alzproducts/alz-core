<?php

declare(strict_types=1);

namespace App\Application\QuickBooks\Results;

use App\Domain\Access\ValueObjects\ApiKeyToken;
use DateTimeImmutable;
use Webmozart\Assert\Assert;

final readonly class QuickBooksTokenGrantDTO
{
    public function __construct(
        public ApiKeyToken $accessToken,
        public DateTimeImmutable $accessTokenExpiresAt,
        public QuickBooksConnectionDTO $connection,
    ) {
        Assert::true(
            $accessTokenExpiresAt <= $connection->refreshTokenExpiresAt,
            'An access token cannot outlive the refresh token it was granted with',
        );
    }
}

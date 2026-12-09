<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\QuickBooks\ValueObjects;

use App\Domain\Access\ValueObjects\ApiKeyToken;
use App\Domain\QuickBooks\ValueObjects\QuickBooksConnection;
use App\Domain\QuickBooks\ValueObjects\QuickBooksTokenGrant;
use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(QuickBooksTokenGrant::class)]
final class QuickBooksTokenGrantTest extends TestCase
{
    private const string REFRESH_EXPIRES_AT = '2026-12-01T10:00:00+00:00';

    #[Test]
    public function it_accepts_an_access_token_expiring_before_the_refresh_token(): void
    {
        $expiresAt = new DateTimeImmutable('2026-11-18T11:00:00+00:00');

        $grant = self::grant($expiresAt);

        self::assertSame($expiresAt, $grant->accessTokenExpiresAt);
    }

    #[Test]
    public function it_accepts_an_access_token_expiring_with_the_refresh_token(): void
    {
        $expiresAt = new DateTimeImmutable(self::REFRESH_EXPIRES_AT);

        $grant = self::grant($expiresAt);

        self::assertSame($expiresAt, $grant->accessTokenExpiresAt);
    }

    #[Test]
    public function it_rejects_an_access_token_outliving_the_refresh_token(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('An access token cannot outlive the refresh token it was granted with');

        self::grant(new DateTimeImmutable('2026-12-01T10:00:01+00:00'));
    }

    private static function grant(DateTimeImmutable $accessTokenExpiresAt): QuickBooksTokenGrant
    {
        return new QuickBooksTokenGrant(
            accessToken: new ApiKeyToken('access-token'),
            accessTokenExpiresAt: $accessTokenExpiresAt,
            connection: new QuickBooksConnection(
                refreshToken: new ApiKeyToken('refresh-token'),
                refreshTokenExpiresAt: new DateTimeImmutable(self::REFRESH_EXPIRES_AT),
                refreshTokenHardExpiresAt: null,
            ),
        );
    }
}

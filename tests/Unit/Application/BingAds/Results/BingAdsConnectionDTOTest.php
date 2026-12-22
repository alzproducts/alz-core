<?php

declare(strict_types=1);

namespace Tests\Unit\Application\BingAds\Results;

use App\Application\BingAds\Results\BingAdsConnectionDTO;
use App\Domain\Access\ValueObjects\ApiKeyToken;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(BingAdsConnectionDTO::class)]
final class BingAdsConnectionDTOTest extends TestCase
{
    #[Test]
    public function it_fingerprints_the_seed_token_with_sha256_and_keeps_the_refresh_token(): void
    {
        $connection = BingAdsConnectionDTO::seededFrom(new ApiKeyToken('seed-a'), new ApiKeyToken('rotated-1'));

        $this->assertSame(\hash('sha256', 'seed-a'), $connection->seedTokenSha256);
        $this->assertSame('rotated-1', $connection->refreshToken->value);
    }

    #[Test]
    public function it_is_seeded_from_the_same_token_only(): void
    {
        $connection = BingAdsConnectionDTO::seededFrom(new ApiKeyToken('seed-a'), new ApiKeyToken('rotated-1'));

        $this->assertTrue($connection->isSeededFrom(new ApiKeyToken('seed-a')));
        $this->assertFalse($connection->isSeededFrom(new ApiKeyToken('seed-b')));
        $this->assertFalse($connection->isSeededFrom(new ApiKeyToken('rotated-1')));
    }

    #[Test]
    public function it_rejects_a_fingerprint_that_is_not_a_lowercase_sha256_digest(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new BingAdsConnectionDTO(new ApiKeyToken('rotated-1'), \mb_strtoupper(\hash('sha256', 'seed-a')));
    }

    #[Test]
    public function it_rejects_a_fingerprint_with_trailing_characters(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new BingAdsConnectionDTO(new ApiKeyToken('rotated-1'), \hash('sha256', 'seed-a') . 'f');
    }
}

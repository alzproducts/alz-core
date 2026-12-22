<?php

declare(strict_types=1);

namespace App\Application\BingAds\Results;

use App\Domain\Access\ValueObjects\ApiKeyToken;
use Webmozart\Assert\Assert;

/**
 * The latest refresh token Microsoft issued, and a SHA-256 fingerprint of the configured
 * refresh token its rotation chain started from. A changed configured token (a re-consent)
 * no longer matches the fingerprint, so the chain is abandoned for the new token.
 */
final readonly class BingAdsConnectionDTO
{
    public function __construct(
        public ApiKeyToken $refreshToken,
        public string $seedTokenSha256,
    ) {
        Assert::regex($seedTokenSha256, '/^[0-9a-f]{64}$/', 'Seed token fingerprint must be a lowercase SHA-256 hex digest');
    }

    public static function seededFrom(ApiKeyToken $seedToken, ApiKeyToken $refreshToken): self
    {
        return new self($refreshToken, self::fingerprint($seedToken));
    }

    public function isSeededFrom(ApiKeyToken $seedToken): bool
    {
        return \hash_equals($this->seedTokenSha256, self::fingerprint($seedToken));
    }

    private static function fingerprint(ApiKeyToken $token): string
    {
        return \hash('sha256', $token->value);
    }
}

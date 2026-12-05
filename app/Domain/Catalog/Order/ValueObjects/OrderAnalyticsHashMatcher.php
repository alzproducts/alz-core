<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Order\ValueObjects;

use DateTimeImmutable;
use Webmozart\Assert\Assert;

final readonly class OrderAnalyticsHashMatcher
{
    /**
     * @param array<string, int|string> $existingHashSet
     */
    public static function existsInHashes(
        array $existingHashSet,
        int $orderReference,
        DateTimeImmutable $orderPlacedAt,
        string $configuredSalt,
    ): bool {
        $candidates = self::generateCandidateHashes($orderReference, $orderPlacedAt, $configuredSalt);

        foreach ($candidates as $hash) {
            if (\array_key_exists($hash, $existingHashSet)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    public static function generateCandidateHashes(
        int $orderReference,
        DateTimeImmutable $orderPlacedAt,
        string $configuredSalt,
    ): array {
        Assert::greaterThan($orderReference, 0, 'Order reference must be positive');
        Assert::notEmpty($configuredSalt, 'Analytics salt cannot be empty');

        $fallbackSalt = self::buildFallbackSalt($orderPlacedAt);
        $referenceStr = (string) $orderReference;

        return [
            self::sha256Hash($referenceStr . $configuredSalt),
            self::sha256Hash($referenceStr . $fallbackSalt),
            self::legacyBase64Hash($referenceStr . $configuredSalt),
            self::legacyBase64Hash($referenceStr . $fallbackSalt),
        ];
    }

    private static function sha256Hash(string $input): string
    {
        return \hash('sha256', $input);
    }

    private static function legacyBase64Hash(string $input): string
    {
        $base64 = \base64_encode($input);
        $stripped = \preg_replace('/[^a-zA-Z0-9]/', '', $base64);

        Assert::string($stripped);

        return \mb_substr($stripped, 0, 32);
    }

    private static function buildFallbackSalt(DateTimeImmutable $orderPlacedAt): string
    {
        return 'alz-' . $orderPlacedAt->getTimestamp();
    }
}

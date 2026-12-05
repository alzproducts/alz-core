<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Order\ValueObjects;

use DateTimeImmutable;
use Webmozart\Assert\Assert;

final readonly class OrderAnalyticsHashMatcher
{
    private const string TIMESTAMP_FALLBACK_SALT_PREFIX = 'alz-';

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
     * @return array{
     *     sha256ConfiguredSalt: string,
     *     sha256TimestampFallbackSalt: string,
     *     legacyBase64ConfiguredSalt: string,
     *     legacyBase64TimestampFallbackSalt: string,
     * }
     */
    public static function generateCandidateHashes(
        int $orderReference,
        DateTimeImmutable $orderPlacedAt,
        string $configuredSalt,
    ): array {
        Assert::greaterThan($orderReference, 0, 'Order reference must be positive');
        Assert::notEmpty($configuredSalt, 'Analytics salt cannot be empty');

        $timestampFallbackSalt = self::timestampFallbackSalt($orderPlacedAt);
        $referenceStr = (string) $orderReference;

        return [
            'sha256ConfiguredSalt' => self::sha256Hash($referenceStr . $configuredSalt),
            'sha256TimestampFallbackSalt' => self::sha256Hash($referenceStr . $timestampFallbackSalt),
            'legacyBase64ConfiguredSalt' => self::legacyBase64Hash($referenceStr . $configuredSalt),
            'legacyBase64TimestampFallbackSalt' => self::legacyBase64Hash($referenceStr . $timestampFallbackSalt),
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

    private static function timestampFallbackSalt(DateTimeImmutable $orderPlacedAt): string
    {
        return self::TIMESTAMP_FALLBACK_SALT_PREFIX . $orderPlacedAt->getTimestamp();
    }
}

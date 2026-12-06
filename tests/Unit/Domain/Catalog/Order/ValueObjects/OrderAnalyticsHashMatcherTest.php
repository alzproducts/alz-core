<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Catalog\Order\ValueObjects;

use App\Domain\Catalog\Order\ValueObjects\OrderAnalyticsHashMatcher;
use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(OrderAnalyticsHashMatcher::class)]
final class OrderAnalyticsHashMatcherTest extends TestCase
{
    private const string TEST_SALT = 'MINZM+G8mVxffMb4uHnQAnSn4pSxBsDum9Q96QqlHpQ=';

    private const int TEST_REFERENCE = 111392;

    #[Test]
    public function it_matches_sha256_with_configured_salt(): void
    {
        $orderPlacedAt = new DateTimeImmutable('2026-01-21 09:00:00 UTC');

        $expectedHash = \hash('sha256', self::TEST_REFERENCE . self::TEST_SALT);

        $hashSet = \array_flip([$expectedHash]);

        $exists = OrderAnalyticsHashMatcher::existsInHashes(
            $hashSet,
            self::TEST_REFERENCE,
            $orderPlacedAt,
            self::TEST_SALT,
        );

        $this->assertTrue($exists, 'Should match SHA-256 hash with configured salt');
    }

    #[Test]
    public function it_matches_sha256_with_fallback_salt(): void
    {
        $orderPlacedAt = new DateTimeImmutable('2026-01-21 09:00:00 UTC');
        $timestamp = $orderPlacedAt->getTimestamp();

        $fallbackSalt = 'alz-' . $timestamp;
        $expectedHash = \hash('sha256', self::TEST_REFERENCE . $fallbackSalt);

        $hashSet = \array_flip([$expectedHash]);

        $exists = OrderAnalyticsHashMatcher::existsInHashes(
            $hashSet,
            self::TEST_REFERENCE,
            $orderPlacedAt,
            self::TEST_SALT,
        );

        $this->assertTrue($exists, 'Should match SHA-256 hash with fallback salt (frontend bug)');
    }

    #[Test]
    public function it_matches_legacy_base64_with_configured_salt(): void
    {
        $orderPlacedAt = new DateTimeImmutable('2026-01-21 09:00:00 UTC');

        $input = self::TEST_REFERENCE . self::TEST_SALT;
        $base64 = \base64_encode($input);
        $stripped = \preg_replace('/[^a-zA-Z0-9]/', '', $base64);
        $expectedHash = \mb_substr($stripped, 0, 32);

        $hashSet = \array_flip([$expectedHash]);

        $exists = OrderAnalyticsHashMatcher::existsInHashes(
            $hashSet,
            self::TEST_REFERENCE,
            $orderPlacedAt,
            self::TEST_SALT,
        );

        $this->assertTrue($exists, 'Should match Legacy Base64 hash with configured salt (old browser)');
    }

    #[Test]
    public function it_matches_legacy_base64_with_fallback_salt(): void
    {
        $orderPlacedAt = new DateTimeImmutable('2026-01-21 09:00:00 UTC');
        $timestamp = $orderPlacedAt->getTimestamp();

        $fallbackSalt = 'alz-' . $timestamp;
        $input = self::TEST_REFERENCE . $fallbackSalt;
        $base64 = \base64_encode($input);
        $stripped = \preg_replace('/[^a-zA-Z0-9]/', '', $base64);
        $expectedHash = \mb_substr($stripped, 0, 32);

        $hashSet = \array_flip([$expectedHash]);

        $exists = OrderAnalyticsHashMatcher::existsInHashes(
            $hashSet,
            self::TEST_REFERENCE,
            $orderPlacedAt,
            self::TEST_SALT,
        );

        $this->assertTrue($exists, 'Should match Legacy Base64 hash with fallback salt (old browser + bug)');
    }

    #[Test]
    public function it_returns_false_when_no_match(): void
    {
        $orderPlacedAt = new DateTimeImmutable('2026-01-21 09:00:00 UTC');

        $hashSet = \array_flip([
            'completely_different_hash_that_will_not_match',
            'another_unrelated_hash_value_here_for_testing',
        ]);

        $exists = OrderAnalyticsHashMatcher::existsInHashes(
            $hashSet,
            self::TEST_REFERENCE,
            $orderPlacedAt,
            self::TEST_SALT,
        );

        $this->assertFalse($exists, 'Should return false when no hash variation matches');
    }

    #[Test]
    public function it_returns_false_for_empty_hash_set(): void
    {
        $orderPlacedAt = new DateTimeImmutable('2026-01-21 09:00:00 UTC');

        $exists = OrderAnalyticsHashMatcher::existsInHashes(
            [],
            self::TEST_REFERENCE,
            $orderPlacedAt,
            self::TEST_SALT,
        );

        $this->assertFalse($exists, 'Should return false for empty hash set');
    }

    #[Test]
    public function it_returns_false_for_different_order_reference(): void
    {
        $orderPlacedAt = new DateTimeImmutable('2026-01-21 09:00:00 UTC');

        $expectedHash = \hash('sha256', '111392' . self::TEST_SALT);
        $hashSet = \array_flip([$expectedHash]);

        $exists = OrderAnalyticsHashMatcher::existsInHashes(
            $hashSet,
            111393,
            $orderPlacedAt,
            self::TEST_SALT,
        );

        $this->assertFalse($exists, 'Should not match hash for different order reference');
    }

    #[Test]
    public function it_generates_exactly_four_candidate_hashes(): void
    {
        $orderPlacedAt = new DateTimeImmutable('2026-01-21 09:00:00 UTC');

        $candidates = OrderAnalyticsHashMatcher::generateCandidateHashes(
            self::TEST_REFERENCE,
            $orderPlacedAt,
            self::TEST_SALT,
        );

        $this->assertCount(4, $candidates, 'Should generate exactly 4 candidate hashes');
    }

    #[Test]
    public function it_generates_unique_candidate_hashes(): void
    {
        $orderPlacedAt = new DateTimeImmutable('2026-01-21 09:00:00 UTC');

        $candidates = OrderAnalyticsHashMatcher::generateCandidateHashes(
            self::TEST_REFERENCE,
            $orderPlacedAt,
            self::TEST_SALT,
        );

        $uniqueCandidates = \array_unique($candidates);

        $this->assertCount(4, $uniqueCandidates, 'All 4 candidate hashes should be unique');
    }

    #[Test]
    public function it_generates_deterministic_hashes(): void
    {
        $orderPlacedAt = new DateTimeImmutable('2026-01-21 09:00:00 UTC');

        $candidates1 = OrderAnalyticsHashMatcher::generateCandidateHashes(
            self::TEST_REFERENCE,
            $orderPlacedAt,
            self::TEST_SALT,
        );

        $candidates2 = OrderAnalyticsHashMatcher::generateCandidateHashes(
            self::TEST_REFERENCE,
            $orderPlacedAt,
            self::TEST_SALT,
        );

        $this->assertSame($candidates1, $candidates2, 'Same inputs should produce same candidate hashes');
    }

    #[Test]
    public function it_generates_sha256_hashes_as_64_char_hex(): void
    {
        $orderPlacedAt = new DateTimeImmutable('2026-01-21 09:00:00 UTC');

        $candidates = OrderAnalyticsHashMatcher::generateCandidateHashes(
            self::TEST_REFERENCE,
            $orderPlacedAt,
            self::TEST_SALT,
        );

        $this->assertSame(64, \mb_strlen($candidates['sha256ConfiguredSalt']), 'SHA-256 with configured salt should be 64 chars');
        $this->assertSame(64, \mb_strlen($candidates['sha256TimestampFallbackSalt']), 'SHA-256 with fallback salt should be 64 chars');
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $candidates['sha256ConfiguredSalt']);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $candidates['sha256TimestampFallbackSalt']);
    }

    #[Test]
    public function it_generates_legacy_base64_hashes_as_alphanumeric(): void
    {
        $orderPlacedAt = new DateTimeImmutable('2026-01-21 09:00:00 UTC');

        $candidates = OrderAnalyticsHashMatcher::generateCandidateHashes(
            self::TEST_REFERENCE,
            $orderPlacedAt,
            self::TEST_SALT,
        );

        $this->assertLessThanOrEqual(32, \mb_strlen($candidates['legacyBase64ConfiguredSalt']), 'Legacy Base64 with configured salt should be ≤32 chars');
        $this->assertLessThanOrEqual(32, \mb_strlen($candidates['legacyBase64TimestampFallbackSalt']), 'Legacy Base64 with fallback salt should be ≤32 chars');
        $this->assertMatchesRegularExpression('/^[a-zA-Z0-9]+$/', $candidates['legacyBase64ConfiguredSalt']);
        $this->assertMatchesRegularExpression('/^[a-zA-Z0-9]+$/', $candidates['legacyBase64TimestampFallbackSalt']);
    }

    #[Test]
    public function it_uses_seconds_not_milliseconds_for_fallback_salt(): void
    {
        $orderPlacedAt = new DateTimeImmutable('2026-01-21 09:28:18 UTC');
        $expectedTimestamp = $orderPlacedAt->getTimestamp();

        $this->assertSame(10, \mb_strlen((string) $expectedTimestamp), 'Unix timestamp should be 10 digits (seconds)');

        $fallbackSalt = 'alz-' . $expectedTimestamp;
        $expectedHash = \hash('sha256', self::TEST_REFERENCE . $fallbackSalt);

        $hashSet = \array_flip([$expectedHash]);

        $exists = OrderAnalyticsHashMatcher::existsInHashes(
            $hashSet,
            self::TEST_REFERENCE,
            $orderPlacedAt,
            self::TEST_SALT,
        );

        $this->assertTrue($exists, 'Fallback salt should use seconds (10-digit Unix timestamp)');

        $millisecondsSalt = 'alz-' . ($expectedTimestamp * 1000);
        $wrongHash = \hash('sha256', self::TEST_REFERENCE . $millisecondsSalt);

        $wrongHashSet = \array_flip([$wrongHash]);

        $existsWithWrongHash = OrderAnalyticsHashMatcher::existsInHashes(
            $wrongHashSet,
            self::TEST_REFERENCE,
            $orderPlacedAt,
            self::TEST_SALT,
        );

        $this->assertFalse($existsWithWrongHash, 'Milliseconds-based hash should NOT match');
    }

    #[Test]
    public function it_generates_correct_fallback_salt_format(): void
    {
        $orderPlacedAt = new DateTimeImmutable('2026-01-21 09:00:00 UTC');
        $timestamp = $orderPlacedAt->getTimestamp();

        $candidates = OrderAnalyticsHashMatcher::generateCandidateHashes(
            self::TEST_REFERENCE,
            $orderPlacedAt,
            self::TEST_SALT,
        );

        $expectedFallbackHash = \hash('sha256', self::TEST_REFERENCE . 'alz-' . $timestamp);

        $this->assertSame($expectedFallbackHash, $candidates['sha256TimestampFallbackSalt'], 'Fallback salt format should be "alz-{timestamp}"');
    }

    #[Test]
    public function it_rejects_zero_reference(): void
    {
        $orderPlacedAt = new DateTimeImmutable('2026-01-21 09:00:00 UTC');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Order reference must be positive');

        OrderAnalyticsHashMatcher::generateCandidateHashes(0, $orderPlacedAt, self::TEST_SALT);
    }

    #[Test]
    public function it_rejects_negative_reference(): void
    {
        $orderPlacedAt = new DateTimeImmutable('2026-01-21 09:00:00 UTC');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Order reference must be positive');

        OrderAnalyticsHashMatcher::generateCandidateHashes(-1, $orderPlacedAt, self::TEST_SALT);
    }

    #[Test]
    public function it_rejects_empty_salt(): void
    {
        $orderPlacedAt = new DateTimeImmutable('2026-01-21 09:00:00 UTC');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Analytics salt cannot be empty');

        OrderAnalyticsHashMatcher::generateCandidateHashes(self::TEST_REFERENCE, $orderPlacedAt, '');
    }

    #[Test]
    public function it_accepts_reference_of_one(): void
    {
        $orderPlacedAt = new DateTimeImmutable('2026-01-21 09:00:00 UTC');

        $expectedHash = \hash('sha256', '1' . self::TEST_SALT);
        $hashSet = \array_flip([$expectedHash]);

        $exists = OrderAnalyticsHashMatcher::existsInHashes(
            $hashSet,
            1,
            $orderPlacedAt,
            self::TEST_SALT,
        );

        $this->assertTrue($exists, 'Should accept reference=1 (boundary value)');
    }

    #[Test]
    public function it_handles_different_order_dates_correctly(): void
    {
        $orderPlacedAt1 = new DateTimeImmutable('2026-01-21 09:00:00 UTC');
        $orderPlacedAt2 = new DateTimeImmutable('2026-01-22 10:00:00 UTC');

        $fallbackSalt1 = 'alz-' . $orderPlacedAt1->getTimestamp();
        $hash1 = \hash('sha256', self::TEST_REFERENCE . $fallbackSalt1);
        $hashSet = \array_flip([$hash1]);

        $exists1 = OrderAnalyticsHashMatcher::existsInHashes(
            $hashSet,
            self::TEST_REFERENCE,
            $orderPlacedAt1,
            self::TEST_SALT,
        );
        $this->assertTrue($exists1, 'Order with matching date should match');

        $exists2 = OrderAnalyticsHashMatcher::existsInHashes(
            $hashSet,
            self::TEST_REFERENCE,
            $orderPlacedAt2,
            self::TEST_SALT,
        );
        $this->assertFalse($exists2, 'Order with different date should not match fallback salt hash');
    }

    #[Test]
    public function it_matches_the_shopwired_theme_checkout_page_data_js_legacy_base64_golden_vector(): void
    {
        $candidates = OrderAnalyticsHashMatcher::generateCandidateHashes(
            12345,
            new DateTimeImmutable('2026-01-21 09:00:00 UTC'),
            'test-salt',
        );

        $this->assertSame('MTIzNDV0ZXN0LXNhbHQ', $candidates['legacyBase64ConfiguredSalt']);
    }

    #[Test]
    public function it_handles_legacy_base64_with_short_input(): void
    {
        $orderPlacedAt = new DateTimeImmutable('2026-01-21 09:00:00 UTC');
        $shortReference = 1;
        $shortSalt = 'ab';

        $candidates = OrderAnalyticsHashMatcher::generateCandidateHashes(
            $shortReference,
            $orderPlacedAt,
            $shortSalt,
        );

        $this->assertGreaterThan(0, \mb_strlen($candidates['legacyBase64ConfiguredSalt']), 'Legacy Base64 should handle short input');
        $this->assertLessThanOrEqual(32, \mb_strlen($candidates['legacyBase64ConfiguredSalt']), 'Legacy Base64 should be ≤32 chars');
    }
}

<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Linnworks\Enums;

use App\Application\Linnworks\Enums\OrderSyncTier;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(OrderSyncTier::class)]
final class OrderSyncTierTest extends TestCase
{
    #[Test]
    public function it_has_exactly_four_cases(): void
    {
        $this->assertCount(4, OrderSyncTier::cases());
    }

    #[Test]
    #[DataProvider('tierValuesProvider')]
    public function it_has_correct_string_values(OrderSyncTier $tier, string $expectedValue): void
    {
        $this->assertSame($expectedValue, $tier->value);
    }

    /**
     * @return array<string, array{OrderSyncTier, string}>
     */
    public static function tierValuesProvider(): array
    {
        return [
            'hourly' => [OrderSyncTier::Hourly, 'hourly'],
            'daily' => [OrderSyncTier::Daily, 'daily'],
            'weekly' => [OrderSyncTier::Weekly, 'weekly'],
            'monthly' => [OrderSyncTier::Monthly, 'monthly'],
        ];
    }

    #[Test]
    #[DataProvider('fromDateProvider')]
    public function it_looks_back_from_the_given_now(OrderSyncTier $tier, string $expected): void
    {
        $this->assertSame($expected, $tier->fromDate(self::now())->format(\DATE_ATOM));
    }

    /**
     * @return array<string, array{OrderSyncTier, string}>
     */
    public static function fromDateProvider(): array
    {
        return [
            'hourly looks back 1 hour' => [OrderSyncTier::Hourly, '2026-03-31T11:00:00+00:00'],
            'daily looks back 2 days' => [OrderSyncTier::Daily, '2026-03-29T12:00:00+00:00'],
            'weekly looks back 2 weeks' => [OrderSyncTier::Weekly, '2026-03-17T12:00:00+00:00'],
            'monthly looks back 28 days' => [OrderSyncTier::Monthly, '2026-03-03T12:00:00+00:00'],
        ];
    }

    #[Test]
    public function the_monthly_lookback_stays_inside_the_get_orders_limit(): void
    {
        $this->assertLessThan(OrderSyncTier::GET_ORDERS_MAX_LOOKBACK_DAYS, OrderSyncTier::MONTHLY_LOOKBACK_DAYS);
    }

    #[Test]
    public function tiers_have_progressively_wider_lookback_windows(): void
    {
        $hourly = OrderSyncTier::Hourly->fromDate(self::now());
        $daily = OrderSyncTier::Daily->fromDate(self::now());
        $weekly = OrderSyncTier::Weekly->fromDate(self::now());
        $monthly = OrderSyncTier::Monthly->fromDate(self::now());

        $this->assertGreaterThan($daily, $hourly, 'Hourly should be more recent than daily');
        $this->assertGreaterThan($weekly, $daily, 'Daily should be more recent than weekly');
        $this->assertGreaterThan($monthly, $weekly, 'Weekly should be more recent than monthly');
    }

    private static function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-03-31T12:00:00+00:00');
    }
}

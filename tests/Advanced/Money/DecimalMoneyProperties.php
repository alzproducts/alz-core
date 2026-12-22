<?php

declare(strict_types=1);

namespace Tests\Advanced\Money;

use App\Domain\Shared\Money\ValueObjects\DecimalMoney;
use BcMath\Number;
use Eris\Generator;
use Eris\Generators;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\Advanced\Runner\AbstractPropertyTestCase;
use Tests\Advanced\Runner\WholeNumber;

#[CoversNothing]
final class DecimalMoneyProperties extends AbstractPropertyTestCase
{
    #[Test]
    public function allocate_keeps_the_total(): void
    {
        $this->property(self::assertAllocationKeepsTheTotal(...), ...self::allocations());
    }

    #[Test]
    public function allocate_gives_each_weight_its_exact_share_rounded_up_or_down(): void
    {
        $this->property(self::assertAllocationIsFair(...), ...self::allocations());
    }

    #[Test]
    public function allocate_never_gives_a_larger_weight_less(): void
    {
        $this->property(self::assertAllocationFollowsWeight(...), ...self::allocations());
    }

    #[Test]
    public function round_takes_a_half_away_from_zero(): void
    {
        $this->property(
            static function (int $thousandths, bool $isNegative): void {
                $sign = $isNegative ? -1 : 1;
                $rounded = DecimalMoney::fromString(\bcdiv((string) ($sign * $thousandths), '1000', 3))->round(2);

                self::assertSame(0, $rounded->compare(self::money($sign * \intdiv($thousandths + 5, 10), 2)));
            },
            WholeNumber::between(0, 1_000_000_000),
            Generators::bool(),
        );
    }

    #[Test]
    public function times_then_divided_by_the_same_number_gives_the_amount_back(): void
    {
        $this->property(
            static function (int $pence, int $factor): void {
                $amount = self::money($pence, 2);

                self::assertSame(0, $amount->times($factor)->dividedBy((string) $factor)->compare($amount));
            },
            WholeNumber::between(0, 1_000_000_000),
            WholeNumber::between(1, 100_000),
        );
    }

    /**
     * @return array{Generator<int>, Generator<int>, Generator<mixed>} units, the scale they are counted at, and weights that are not all zero
     */
    private static function allocations(): array
    {
        $positive = WholeNumber::between(1, 100);
        $weight = WholeNumber::between(0, 100);

        return [
            WholeNumber::between(0, 10_000_000),
            WholeNumber::between(0, 4),
            Generators::oneOf(
                Generators::tuple($positive),
                Generators::tuple($weight, $positive),
                Generators::tuple($positive, $weight, $weight),
                Generators::tuple($weight, $weight, $positive, $weight),
            ),
        ];
    }

    /**
     * @param non-empty-list<int> $weights
     */
    private static function assertAllocationKeepsTheTotal(int $units, int $scale, array $weights): void
    {
        self::assertSame($units, \array_sum(self::allocate($units, $scale, $weights)));
    }

    /**
     * @param non-empty-list<int> $weights
     */
    private static function assertAllocationIsFair(int $units, int $scale, array $weights): void
    {
        $total = \array_sum($weights);
        $fairShares = static fn(int $weight): array => $units * $weight % $total === 0
            ? [\intdiv($units * $weight, $total)]
            : [\intdiv($units * $weight, $total), \intdiv($units * $weight, $total) + 1];

        \array_map(
            static fn(int $part, int $weight) => self::assertContains($part, $fairShares($weight)),
            self::allocate($units, $scale, $weights),
            $weights,
        );
    }

    /**
     * @param non-empty-list<int> $weights
     */
    private static function assertAllocationFollowsWeight(int $units, int $scale, array $weights): void
    {
        $parts = self::allocate($units, $scale, $weights);
        \array_multisort($weights, $parts);

        $ascending = $parts;
        \sort($ascending);

        self::assertSame($ascending, $parts);
    }

    /**
     * @param non-empty-list<int> $weights
     *
     * @return non-empty-list<int> the parts, in units of the scale
     */
    private static function allocate(int $units, int $scale, array $weights): array
    {
        return \array_map(
            static fn(DecimalMoney $part): int => (int) ExactNumber::of($part)->mul(new Number(10)->pow($scale))->value,
            self::money($units, $scale)->allocate($scale, ...$weights),
        );
    }

    private static function money(int $units, int $scale): DecimalMoney
    {
        return DecimalMoney::fromString(\bcdiv((string) $units, \bcpow('10', (string) $scale), $scale));
    }
}

<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Shared\Money\ValueObjects;

use App\Domain\Shared\Money\ValueObjects\SignedMoney;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(SignedMoney::class)]
final class SignedMoneyTest extends TestCase
{
    /**
     * @return iterable<string, array{string, int, string}>
     */
    public static function formats(): iterable
    {
        yield 'two places kept' => ['10.00', 2, '10.00'];
        yield 'integer padded' => ['10', 2, '10.00'];
        yield 'negative' => ['-12.50', 2, '-12.50'];
        yield 'zero' => ['0', 2, '0.00'];
        yield 'half rounds away from zero' => ['2.345', 2, '2.35'];
        yield 'negative half rounds away from zero' => ['-2.345', 2, '-2.35'];
        yield 'negative rounding to zero is unsigned' => ['-0.004', 2, '0.00'];
        yield 'whole units' => ['7.5', 0, '8'];
    }

    #[Test]
    #[DataProvider('formats')]
    public function it_formats_to_the_given_decimal_places(string $amount, int $decimals, string $expected): void
    {
        self::assertSame($expected, SignedMoney::fromString($amount)->format($decimals));
    }

    #[Test]
    public function it_formats_to_two_places_by_default(): void
    {
        self::assertSame('3.10', SignedMoney::fromString('3.1')->format());
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function signs(): iterable
    {
        yield 'negative' => ['-0.01', true];
        yield 'zero' => ['0.00', false];
        yield 'positive' => ['0.01', false];
    }

    #[Test]
    #[DataProvider('signs')]
    public function it_knows_whether_it_is_negative(string $amount, bool $negative): void
    {
        self::assertSame($negative, SignedMoney::fromString($amount)->isNegative());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function nonDecimals(): iterable
    {
        yield 'empty' => [''];
        yield 'word' => ['ten'];
        yield 'exponent' => ['1e5'];
        yield 'leading plus' => ['+1.00'];
        yield 'trailing point' => ['1.'];
        yield 'padded' => [' 1.00'];
    }

    #[Test]
    #[DataProvider('nonDecimals')]
    public function it_rejects_a_string_that_is_not_a_plain_decimal(string $amount): void
    {
        $this->expectException(InvalidArgumentException::class);

        SignedMoney::fromString($amount);
    }

    #[Test]
    public function it_rejects_negative_decimal_places(): void
    {
        $this->expectException(InvalidArgumentException::class);

        SignedMoney::fromString('1.00')->format(-1);
    }
}

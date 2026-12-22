<?php

declare(strict_types=1);

namespace Tests\Advanced\QuickBooks;

use App\Domain\Shared\Money\ValueObjects\DecimalMoney;
use PHPUnit\Framework\Assert;
use Tests\Advanced\Money\ExactNumber;

/**
 * Whole pence, the independent arithmetic these properties check money against.
 */
final class Pence
{
    public static function toMoney(int $pence): DecimalMoney
    {
        return DecimalMoney::fromString(\bcdiv((string) $pence, '100', 2));
    }

    public static function of(DecimalMoney $money): int
    {
        $pence = ExactNumber::of($money)->mul(100);
        Assert::assertSame(0, $pence->compare($pence->floor()), "{$money->toString()} is not a whole number of pence");

        return (int) $pence->value;
    }
}

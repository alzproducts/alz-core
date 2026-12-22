<?php

declare(strict_types=1);

namespace Tests\Advanced\Money;

use App\Domain\Shared\Money\ValueObjects\DecimalMoney;
use BcMath\Number;
use Webmozart\Assert\Assert;

final class ExactNumber
{
    public static function of(DecimalMoney $money): Number
    {
        $decimal = $money->toString();
        Assert::numeric($decimal);

        return new Number($decimal);
    }
}

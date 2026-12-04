<?php

declare(strict_types=1);

namespace App\DevTools\PHPStan\Rules\Architecture\Fixtures\NoDecimalMoneyIdentityComparisonRule;

use App\Domain\Shared\Money\ValueObjects\DecimalMoney;

final class Comparisons
{
    public function compare(DecimalMoney $a, DecimalMoney $b, ?DecimalMoney $maybe): array
    {
        return [
            $a === $b,
            $a !== $b,
            $a->compare($b) === 0,
            $maybe === null,
        ];
    }
}

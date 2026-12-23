<?php

declare(strict_types=1);

namespace Tests\Advanced\Sales;

/**
 * The one product under test: a parent and two variations, of which the first has no base price of its own.
 */
enum SaleSku: string
{
    case Parent = 'SALE-PARENT';

    case InheritingVariation = 'SALE-INHERITS';

    case PricedVariation = 'SALE-OWN-PRICE';

    /**
     * @return non-empty-list<non-empty-list<self>>
     */
    public static function combinations(): array
    {
        return [
            [self::Parent],
            [self::InheritingVariation],
            [self::PricedVariation],
            [self::Parent, self::InheritingVariation],
            [self::Parent, self::PricedVariation],
            [self::InheritingVariation, self::PricedVariation],
            [self::Parent, self::InheritingVariation, self::PricedVariation],
        ];
    }
}

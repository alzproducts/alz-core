<?php

declare(strict_types=1);

namespace Tests\Advanced\Sales;

/**
 * How ShopWired misbehaves while one step runs.
 */
enum Fault
{
    case None;

    case PricesRefused;

    case OnePriceRefused;

    case PriceReplyLost;

    case CategoriesRefused;

    case CategoriesRefusedOnEveryTry;

    case CategoryReplyLost;

    case FieldsRefused;

    case FieldReplyLost;

    /**
     * @return non-empty-list<self>
     */
    public static function onPriceCalls(): array
    {
        return [self::None, self::None, self::None, self::PricesRefused, self::OnePriceRefused, self::PriceReplyLost];
    }

    /**
     * @return non-empty-list<self>
     */
    public static function onJobs(): array
    {
        return [
            self::None,
            self::None,
            self::CategoriesRefused,
            self::CategoriesRefusedOnEveryTry,
            self::CategoryReplyLost,
            self::FieldsRefused,
            self::FieldReplyLost,
        ];
    }
}

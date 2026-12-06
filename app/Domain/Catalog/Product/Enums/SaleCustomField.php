<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Product\Enums;

enum SaleCustomField: string
{
    case DateStart = 'sale_date_start';
    case DateEnd = 'sale_date_end';
    case Reason = 'sale_reason';
    case Comments = 'sale_comments';
    case EndsStock = 'sale_ends_stock';

    /**
     * @return array<string, string>
     */
    public static function emptyValues(): array
    {
        return \array_combine(
            \array_column(self::cases(), 'value'),
            \array_fill(0, \count(self::cases()), ''),
        );
    }
}

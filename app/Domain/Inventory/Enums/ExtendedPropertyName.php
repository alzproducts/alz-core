<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Enums;

enum ExtendedPropertyName: string
{
    case ShopId = 'ShopID';

    case SellingPriceGross = 'SellingPriceGross';

    case SellingPriceNet = 'SellingPriceNet';

    case IsInSale = 'is_in_sale';
}

<?php

declare(strict_types=1);

namespace App\Application\Catalog\Enums;

enum ProductProfitByProductSortField: string
{
    case Profit = 'profit';
    case NetSales = 'net_sales';
    case Units = 'units';
    case MarginPct = 'margin_pct';
    case SkuCount = 'sku_count';
}

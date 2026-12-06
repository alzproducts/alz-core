<?php

declare(strict_types=1);

namespace App\Application\Inventory\Enums;

enum LockName: string
{
    case SkuGeneration = 'sku-generation';

    case StockSync = 'stock-sync-to-shopwired';

    case QuickBooksTokenRefresh = 'quickbooks-token-refresh';
}

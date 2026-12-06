<?php

declare(strict_types=1);

namespace App\Application\Enums;

enum SyncCursorType: string
{
    case LinnworksStockDelta = 'linnworks_stock_delta';

    case LinnworksStockItemFull = 'linnworks_stock_item_full';

    case LinnworksOrdersCursor = 'linnworks_orders_cursor';
}

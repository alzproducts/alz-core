<?php

declare(strict_types=1);

namespace App\Domain\Catalog\CustomFields\Enums;

enum CustomFieldProductSettingsField: string
{
    case StockItemUpdateMode = 'stock_item_update_mode';

    public function isClearable(): bool
    {
        return true;
    }
}

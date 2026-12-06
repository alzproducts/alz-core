<?php

declare(strict_types=1);

namespace App\Domain\Catalog\CustomFields\Enums;

use App\Domain\Shared\Validation\Contracts\ClearableColumnInterface;

enum CustomFieldProductSettingsField: string implements ClearableColumnInterface
{
    case StockItemUpdateMode = 'stock_item_update_mode';

    public function isClearable(): bool
    {
        return true;
    }
}

<?php

declare(strict_types=1);

namespace Tests\Advanced\Stock;

use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Inventory\ValueObjects\ItemStockLevel;

final class ItemLevels
{
    /**
     * @param array<string, int> $stock
     *
     * @return list<ItemStockLevel>
     */
    public static function of(array $stock): array
    {
        $levels = [];
        foreach ($stock as $sku => $quantity) {
            $levels[] = new ItemStockLevel(Sku::fromTrusted($sku), $quantity);
        }

        return $levels;
    }
}

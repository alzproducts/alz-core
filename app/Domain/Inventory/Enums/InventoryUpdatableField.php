<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Enums;

enum InventoryUpdatableField
{
    case Category;
    case MinimumLevel;
    case JIT;
    case RetailPrice;
    case PurchasePrice;
    case BinRack;
    case Barcode;
    case Weight;
    case Title;
}

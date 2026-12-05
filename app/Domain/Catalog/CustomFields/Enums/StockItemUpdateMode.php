<?php

declare(strict_types=1);

namespace App\Domain\Catalog\CustomFields\Enums;

enum StockItemUpdateMode: string
{
    case Single = 'single';
    case AllVariants = 'all_variants';
}

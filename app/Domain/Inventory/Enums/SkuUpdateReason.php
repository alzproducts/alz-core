<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Enums;

enum SkuUpdateReason: string
{
    case ShortenLongSku = 'shorten_long_sku';
    case FixSkuMismatch = 'fix_sku_mismatch';
    case StandardizeFormat = 'standardize_format';
    case MergeProducts = 'merge_products';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::ShortenLongSku => 'Shorten long SKU',
            self::FixSkuMismatch => 'Fix SKU mismatch',
            self::StandardizeFormat => 'Standardize format',
            self::MergeProducts => 'Merge products',
            self::Other => 'Other',
        };
    }
}

<?php

declare(strict_types=1);

namespace App\Infrastructure\Linnworks\Queries;

use Spatie\LaravelData\Data;

/**
 * @internal
 */
final class ArchivedStockItemFullRow extends Data
{
    public function __construct(
        public readonly string $pkStockItemID,
        public readonly string $ItemNumber,
        public readonly string $ItemTitle,
        public readonly ?string $BarcodeNumber,
        public readonly string $PurchasePrice,
        public readonly string $RetailPrice,
        public readonly string $TaxRate,
        public readonly string $Weight,
        public readonly string $DimHeight,
        public readonly string $DimWidth,
        public readonly string $DimDepth,
        public readonly string $bContainsComposites,
        public readonly string $CategoryId,
        public readonly ?string $CategoryName,
        public readonly ?string $CreationDate,
        public readonly string $IsArchived,
        public readonly string $bLogicalDelete,
    ) {}
}

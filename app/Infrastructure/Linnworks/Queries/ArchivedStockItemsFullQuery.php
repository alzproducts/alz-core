<?php

declare(strict_types=1);

namespace App\Infrastructure\Linnworks\Queries;

use App\Application\Linnworks\DTOs\ArchivedStockItemDTO;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Inventory\Enums\WeightUnit;
use App\Domain\Inventory\ValueObjects\Dimensions;
use App\Domain\Inventory\ValueObjects\StockItemFull;
use App\Domain\Inventory\ValueObjects\Weight;
use App\Domain\ValueObjects\Guid;
use App\Infrastructure\Linnworks\Responses\SqlQueryResponse;
use App\Infrastructure\Linnworks\Support\LinnworksDateParser;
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

/**
 * @extends AbstractLinnworksQuery<list<ArchivedStockItemDTO>>
 */
final readonly class ArchivedStockItemsFullQuery extends AbstractLinnworksQuery
{
    protected function buildQueryBody(): string
    {
        return <<<'SQL'
            SELECT
                s.pkStockItemID, s.ItemNumber, s.ItemTitle, s.BarcodeNumber, s.PurchasePrice, s.RetailPrice, s.TaxRate,
                s.Weight, s.DimHeight, s.DimWidth, s.DimDepth, s.bContainsComposites, s.CategoryId, c.CategoryName,
                s.CreationDate, s.IsArchived, s.bLogicalDelete
            FROM [StockItem] s
            LEFT JOIN [ProductCategories] c ON c.CategoryId = s.CategoryId
            WHERE s.IsArchived = 1 AND s.ItemNumber IS NOT NULL AND s.ItemNumber <> ''
              AND NOT EXISTS (
                SELECT 1 FROM [StockItem] s2
                WHERE s2.ItemNumber = s.ItemNumber AND s2.pkStockItemID <> s.pkStockItemID
              )
            ORDER BY s.pkStockItemID
            SQL;
    }

    /**
     * @return list<ArchivedStockItemDTO>
     *
     * @throws InvalidApiResponseException
     */
    public function mapResponse(SqlQueryResponse $response): array
    {
        return \array_map(
            fn(array $row): ArchivedStockItemDTO => $this->toArchivedStockItem(ArchivedStockItemFullRow::from($row)),
            $response->results,
        );
    }

    /**
     * @throws InvalidApiResponseException
     */
    private function toArchivedStockItem(ArchivedStockItemFullRow $row): ArchivedStockItemDTO
    {
        return new ArchivedStockItemDTO(
            stockItem: $this->toDomain($row),
            isArchived: $row->IsArchived === 'True',
            isLogicallyDeleted: $row->bLogicalDelete === 'True',
        );
    }

    /**
     * @throws InvalidApiResponseException
     */
    private function toDomain(ArchivedStockItemFullRow $row): StockItemFull
    {
        $taxRate = (float) $row->TaxRate;

        return new StockItemFull(
            stockItemId: Guid::fromTrusted($row->pkStockItemID)->value,
            sku: $row->ItemNumber,
            title: $row->ItemTitle,
            barcode: $row->BarcodeNumber ?? '',
            quantity: 0,
            available: 0,
            inOrder: 0,
            due: 0,
            minimumLevel: 0,
            jit: false,
            purchasePrice: (float) $row->PurchasePrice,
            retailPrice: (float) $row->RetailPrice,
            taxRate: $taxRate < 0 ? null : $taxRate,
            weight: new Weight(\max(0.0, (float) $row->Weight), WeightUnit::Kilogram),
            dimensions: new Dimensions(
                \max(0.0, (float) $row->DimHeight),
                \max(0.0, (float) $row->DimWidth),
                \max(0.0, (float) $row->DimDepth),
            ),
            isComposite: $row->bContainsComposites === 'True',
            categoryId: $row->CategoryId,
            categoryName: $row->CategoryName ?? 'Default',
            createdAt: LinnworksDateParser::parse($row->CreationDate),
        );
    }
}

<?php

declare(strict_types=1);

namespace App\Infrastructure\Linnworks\Responses;

use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Inventory\Enums\WeightUnit;
use App\Domain\Inventory\ValueObjects\Dimensions;
use App\Domain\Inventory\ValueObjects\StockItemExtendedProperty;
use App\Domain\Inventory\ValueObjects\StockItemFull;
use App\Domain\Inventory\ValueObjects\StockItemSupplier;
use App\Domain\Inventory\ValueObjects\Weight;
use App\Infrastructure\Contracts\DomainConvertibleInterface;
use App\Infrastructure\Linnworks\Support\PascalCaseMapper;
use Carbon\CarbonImmutable;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;

#[MapInputName(PascalCaseMapper::class)]
final class StockItemFullResponse extends Data implements DomainConvertibleInterface
{
    /**
     * @param list<StockLevelResponse> $stockLevels
     * @param list<ExtendedPropertyResponse> $itemExtendedProperties
     * @param list<StockItemSupplierResponse> $suppliers
     */
    public function __construct(
        public readonly string $stockItemId,
        public readonly int $stockItemIntId,
        public readonly string $itemNumber,
        public readonly string $itemTitle,
        public readonly string $barcodeNumber,
        public readonly float $purchasePrice,
        public readonly float $retailPrice,
        public readonly float $taxRate,
        public readonly float $weight,
        public readonly float $height,
        public readonly float $width,
        public readonly float $depth,
        public readonly string $categoryId,
        public readonly string $categoryName,
        public readonly bool $isBatchedStockType,
        public readonly int $inventoryTrackingType,
        public readonly ?bool $isVariationParent = null,
        public readonly ?string $creationDate = null,
        #[DataCollectionOf(StockLevelResponse::class)]
        public readonly array $stockLevels = [],
        #[DataCollectionOf(ExtendedPropertyResponse::class)]
        public readonly array $itemExtendedProperties = [],
        #[DataCollectionOf(StockItemSupplierResponse::class)]
        public readonly array $suppliers = [],
        public readonly ?bool $isCompositeParent = null,
    ) {}

    public function toDomain(): StockItemFull
    {
        $defaultStock = $this->findDefaultLocationStock();

        return new StockItemFull(
            stockItemId: $this->stockItemId,
            sku: $this->itemNumber,
            title: $this->itemTitle,
            barcode: $this->barcodeNumber,
            quantity: $defaultStock !== null ? $defaultStock->stockLevel : 0,
            available: $defaultStock !== null ? $defaultStock->available : 0,
            inOrder: $defaultStock !== null ? $defaultStock->inOrders : 0,
            due: $defaultStock !== null ? $defaultStock->due : 0,
            minimumLevel: $defaultStock !== null ? $defaultStock->minimumLevel : 0,
            jit: $defaultStock !== null ? $defaultStock->jit : false,
            purchasePrice: $this->purchasePrice,
            retailPrice: $this->retailPrice,
            taxRate: $this->taxRate < 0 ? null : $this->taxRate,
            weight: new Weight($this->weight, WeightUnit::Kilogram),
            dimensions: new Dimensions($this->height, $this->width, $this->depth),
            isComposite: $this->isCompositeParent,
            categoryId: $this->categoryId,
            categoryName: $this->categoryName,
            createdAt: $this->creationDate !== null
                ? CarbonImmutable::parse($this->creationDate)->toDateTimeImmutable()
                : null,
            extendedProperties: $this->mapExtendedProperties(),
            suppliers: $this->mapSuppliers(),
        );
    }

    private function findDefaultLocationStock(): ?StockLevelResponse
    {
        return \array_find(
            $this->stockLevels,
            static fn(StockLevelResponse $level): bool => $level->isDefaultLocation(),
        );
    }

    /**
     * @return list<StockItemExtendedProperty>
     *
     * @throws InvalidApiResponseException
     */
    private function mapExtendedProperties(): array
    {
        return \array_map(
            static fn(ExtendedPropertyResponse $ep): StockItemExtendedProperty => $ep->toDomain(),
            $this->itemExtendedProperties,
        );
    }

    /**
     * @return list<StockItemSupplier>
     *
     * @throws InvalidApiResponseException
     */
    private function mapSuppliers(): array
    {
        return \array_map(
            static fn(StockItemSupplierResponse $supplier): StockItemSupplier => $supplier->toDomain(),
            $this->suppliers,
        );
    }
}

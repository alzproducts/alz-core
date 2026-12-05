<?php

declare(strict_types=1);

namespace App\Domain\Inventory\ValueObjects;

use DateTimeImmutable;
use Webmozart\Assert\Assert;

final readonly class StockItemFull
{
    /**
     * @param list<StockItemExtendedProperty> $extendedProperties
     * @param list<StockItemSupplier> $suppliers
     */
    public function __construct(
        public string $stockItemId,
        public string $sku,
        public string $title,
        public string $barcode,
        public int $quantity,
        public int $available,
        public int $inOrder,
        public int $due,
        public int $minimumLevel,
        public bool $jit,
        public float $purchasePrice,
        public float $retailPrice,
        public ?float $taxRate,
        public Weight $weight,
        public Dimensions $dimensions,
        public ?bool $isComposite,
        public string $categoryId,
        public string $categoryName,
        public ?DateTimeImmutable $createdAt = null,
        public array $extendedProperties = [],
        public array $suppliers = [],
    ) {
        Assert::notEmpty($stockItemId, 'Stock item ID cannot be empty');
    }

    public function hasExtendedProperties(): bool
    {
        return $this->extendedProperties !== [];
    }

    public function getExtendedProperty(string $name): ?StockItemExtendedProperty
    {
        return \array_find(
            $this->extendedProperties,
            static fn(StockItemExtendedProperty $property): bool => $property->name === $name,
        );
    }

    public function getExtendedPropertyValue(string $name): ?string
    {
        return $this->getExtendedProperty($name)?->value;
    }

    public function hasSuppliers(): bool
    {
        return $this->suppliers !== [];
    }

    public function getDefaultSupplier(): ?StockItemSupplier
    {
        return \array_find(
            $this->suppliers,
            static fn(StockItemSupplier $supplier): bool => $supplier->isDefault,
        );
    }
}

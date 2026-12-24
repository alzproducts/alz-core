<?php

declare(strict_types=1);

namespace Tests\Advanced\SkuRename;

use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Domain\Inventory\ValueObjects\Dimensions;
use App\Domain\Inventory\ValueObjects\StockItemFull;
use App\Domain\Inventory\ValueObjects\Weight;
use App\Domain\ValueObjects\Guid;

/**
 * Two stock items, which may share a SKU: staff rename a product to a SKU already in use when they merge products.
 */
final class InMemoryLinnworks
{
    private const string OTHER_ITEM_ID = '550e8400-e29b-41d4-a716-446655440001';

    private const string RENAMED_ITEM_ID = '550e8400-e29b-41d4-a716-446655440000';

    public function __construct(private readonly FaultScript $faults, private string $sku, private string $otherItemSku) {}

    public function sku(): string
    {
        return $this->sku;
    }

    public function stockItemId(Sku|Guid $identifier): Guid
    {
        return $this->faults->during(CalledSystem::Linnworks, 'look-up', fn(): Guid => new Guid($this->idOf($identifier)));
    }

    public function rename(Sku|Guid $identifier, Sku $newSku): void
    {
        $this->faults->during(CalledSystem::Linnworks, "rename to {$newSku->value}", function () use ($identifier, $newSku): void {
            if ($this->idOf($identifier) === self::RENAMED_ITEM_ID) {
                $this->sku = $newSku->value;
            } else {
                $this->otherItemSku = $newSku->value;
            }
        });
    }

    public function stockItem(Sku|Guid $identifier): StockItemFull
    {
        return $this->faults->during(CalledSystem::Linnworks, 'read', function () use ($identifier): StockItemFull {
            $id = $this->idOf($identifier);

            return self::itemHolding($id, $id === self::RENAMED_ITEM_ID ? $this->sku : $this->otherItemSku);
        });
    }

    /**
     * The other item comes first, so a look-up by a shared SKU finds the wrong one.
     */
    private function idOf(Sku|Guid $identifier): string
    {
        return match ($identifier->value) {
            self::OTHER_ITEM_ID, $this->otherItemSku => self::OTHER_ITEM_ID,
            self::RENAMED_ITEM_ID, $this->sku => self::RENAMED_ITEM_ID,
            default => throw new ResourceNotFoundException(CalledSystem::Linnworks->value, 'stock item', $identifier->value),
        };
    }

    private static function itemHolding(string $id, string $sku): StockItemFull
    {
        return new StockItemFull(
            stockItemId: $id,
            sku: $sku,
            title: 'Test Item',
            barcode: '',
            quantity: 0,
            available: 0,
            inOrder: 0,
            due: 0,
            minimumLevel: 0,
            jit: false,
            purchasePrice: 0.0,
            retailPrice: 0.0,
            taxRate: null,
            weight: Weight::zero(),
            dimensions: Dimensions::zero(),
            isComposite: false,
            categoryId: '00000000-0000-0000-0000-000000000000',
            categoryName: 'Default',
        );
    }
}

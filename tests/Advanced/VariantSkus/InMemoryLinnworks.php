<?php

declare(strict_types=1);

namespace Tests\Advanced\VariantSkus;

use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Domain\Inventory\Commands\AddInventoryItemCommand;
use App\Domain\Inventory\ValueObjects\Dimensions;
use App\Domain\Inventory\ValueObjects\StockItemFull;
use App\Domain\Inventory\ValueObjects\Weight;
use App\Domain\ValueObjects\Guid;

/**
 * The stock items Linnworks holds, changed only by the calls it saves.
 */
final class InMemoryLinnworks
{
    private const string SERVICE = 'Linnworks';

    private const int LAST_NUMBER_IN_USE = 1000;

    /** @var array<string, string> stock item id => SKU */
    public private(set) array $skus = [];

    private int $idsMade = 0;

    private int $itemsMadeByStaff = 0;

    public function __construct(private readonly AttemptFaults $faults) {}

    /**
     * intentional: the number after the highest in use, so the number of a deleted item is given out again. Nothing says
     * Linnworks keeps it back, and a SKU still held in ShopWired then clashes with the next one.
     */
    public function newItemNumber(): Sku
    {
        return $this->faults->whileReading(
            VendorCall::NewItemNumber,
            fn(): Sku => Sku::fromTrusted((string) (\max([self::LAST_NUMBER_IN_USE, ...\array_map(\intval(...), \array_values($this->skus))]) + 1)),
        );
    }

    public function newStockItemId(): Guid
    {
        return new Guid(\sprintf('550e8400-e29b-41d4-a716-%012d', ++$this->idsMade));
    }

    public function add(Guid $stockItemId, Guid $categoryId, AddInventoryItemCommand $command): void
    {
        $this->faults->whileChanging(VendorCall::AddItem, function () use ($stockItemId, $command): void {
            if (\in_array($command->sku->value, $this->skus, true)) {
                throw new InvalidApiRequestException(self::SERVICE, 'Item number already exists');
            }

            $this->skus[$stockItemId->value] = $command->sku->value;
        });
    }

    public function item(Sku|Guid $identifier): StockItemFull
    {
        return $this->faults->whileReading(VendorCall::ReadItem, fn(): StockItemFull => $this->requireItem($identifier));
    }

    /**
     * For the supplier, extended property and image, which no rule here looks at.
     */
    public function setUp(VendorCall $call, Sku|Guid $identifier): void
    {
        $this->faults->whileChanging($call, function () use ($identifier): void {
            $this->requireItem($identifier);
        });
    }

    public function delete(Sku|Guid $identifier): void
    {
        $this->faults->whileChanging(VendorCall::DeleteItem, function () use ($identifier): void {
            unset($this->skus[$this->requireItem($identifier)->stockItemId]);
        });
    }

    public function addItemByStaff(): string
    {
        return $this->skus[$this->newStockItemId()->value] = \sprintf('STAFF-%d', ++$this->itemsMadeByStaff);
    }

    private function requireItem(Sku|Guid $identifier): StockItemFull
    {
        $id = $identifier instanceof Guid ? $identifier->value : (string) \array_search($identifier->value, $this->skus, true);

        return new StockItemFull(
            stockItemId: $id,
            sku: $this->skus[$id] ?? throw new ResourceNotFoundException(self::SERVICE, 'stock item', $identifier->value),
            title: 'Fire exit sign - Large',
            barcode: '',
            quantity: 0,
            available: 0,
            inOrder: 0,
            due: 0,
            minimumLevel: 0,
            jit: false,
            purchasePrice: 0.0,
            retailPrice: 49.99,
            taxRate: null,
            weight: Weight::zero(),
            dimensions: Dimensions::zero(),
            isComposite: false,
            categoryId: '550e8400-e29b-41d4-a716-446655440001',
            categoryName: 'Signs',
        );
    }
}

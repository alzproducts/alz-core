<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Linnworks\UpdateCostPriceBySupplier;

use App\Application\Catalog\Results\CostPriceUpdateResult;
use App\Application\Catalog\Results\FailedCostPriceUpdateResult;
use App\Application\Linnworks\UpdateCostPriceBySupplier\CostPriceBySupplierTransformer;
use App\Application\Linnworks\UpdateCostPriceBySupplier\LinnworksCostPriceWriteDTO;
use App\Domain\Catalog\Product\Commands\UpdateCostPriceCommand;
use App\Domain\Catalog\Product\ValueObjects\EarlierPrices;
use App\Domain\Catalog\Product\ValueObjects\ProductSupplier;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Inventory\ValueObjects\StockItemSupplierStat;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Domain\ValueObjects\Guid;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(CostPriceBySupplierTransformer::class)]
final class CostPriceBySupplierTransformerTest extends TestCase
{
    private const string ITEM_A = 'aaaaaaaa-0000-4000-8000-000000000001';

    private const string ITEM_B = 'bbbbbbbb-0000-4000-8000-000000000002';

    private const string SUPPLIER = 'cccccccc-0000-4000-8000-000000000003';

    private const string OTHER_SUPPLIER = 'dddddddd-0000-4000-8000-000000000004';

    #[Test]
    public function extract_unique_skus_keeps_first_occurrence_order(): void
    {
        $skus = CostPriceBySupplierTransformer::extractUniqueSkus([
            self::command('B-1', 1.0),
            self::command('A-1', 2.0),
            self::command('B-1', 3.0),
        ]);

        self::assertSame(['B-1', 'A-1'], \array_map(static fn(Sku $s): string => $s->value, $skus));
    }

    #[Test]
    public function partition_by_resolution_splits_resolved_from_unknown_skus(): void
    {
        $known = self::command('A-1', 1.0);
        $unknown = self::command('X-9', 2.0);

        [$resolved, $failures] = CostPriceBySupplierTransformer::partitionByResolution(
            [$known, $unknown],
            ['A-1' => new Guid(self::ITEM_A)],
        );

        self::assertSame([$known], $resolved);
        self::assertCount(1, $failures);
        self::assertSame('X-9', $failures[0]->sku->value);
        self::assertSame('SKU not found in Linnworks', $failures[0]->error);
        self::assertNull($failures[0]->stockItemId);
    }

    #[Test]
    public function extract_stock_item_guids_deduplicates_skus_sharing_a_stock_item(): void
    {
        $guidA = new Guid(self::ITEM_A);
        $guidB = new Guid(self::ITEM_B);

        $guids = CostPriceBySupplierTransformer::extractStockItemGuids(
            [self::command('A-1', 1.0), self::command('A-2', 1.0), self::command('B-1', 1.0)],
            ['A-1' => $guidA, 'A-2' => $guidA, 'B-1' => $guidB],
        );

        self::assertSame([$guidA, $guidB], $guids);
    }

    #[Test]
    public function extract_stock_item_guids_rejects_an_unresolved_sku(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('SKU A-1 should be resolved at this point');

        CostPriceBySupplierTransformer::extractStockItemGuids([self::command('A-1', 1.0)], []);
    }

    #[Test]
    public function merge_supplier_prices_applies_new_price_to_the_matching_supplier_stat(): void
    {
        $matching = self::stat(self::ITEM_A, self::SUPPLIER, 5.0);
        $other = self::stat(self::ITEM_A, self::OTHER_SUPPLIER, 7.0);

        [$merged, $failures, $matchedBySku] = CostPriceBySupplierTransformer::mergeSupplierPrices(
            [self::command('A-1', 9.5)],
            ['A-1' => new Guid(self::ITEM_A)],
            new Guid(self::SUPPLIER),
            [self::ITEM_A => [$other, $matching]],
        );

        self::assertSame([], $failures);
        self::assertCount(1, $merged);
        self::assertSame(self::SUPPLIER, $merged[0]->supplierId->value);
        self::assertSame(9.5, $merged[0]->purchasePrice->toNet());
        self::assertSame(['A-1' => $matching], $matchedBySku);
    }

    #[Test]
    public function merge_supplier_prices_looks_up_stats_by_lowercased_stock_item_guid(): void
    {
        $stat = self::stat(self::ITEM_A, self::SUPPLIER, 5.0);

        [$merged, $failures] = CostPriceBySupplierTransformer::mergeSupplierPrices(
            [self::command('A-1', 6.0)],
            ['A-1' => new Guid(\mb_strtoupper(self::ITEM_A))],
            new Guid(self::SUPPLIER),
            [self::ITEM_A => [$stat]],
        );

        self::assertSame([], $failures);
        self::assertSame(6.0, $merged[0]->purchasePrice->toNet());
    }

    #[Test]
    public function merge_supplier_prices_fails_a_sku_whose_stock_item_lacks_the_supplier(): void
    {
        $guid = new Guid(self::ITEM_A);

        [$merged, $failures, $matchedBySku] = CostPriceBySupplierTransformer::mergeSupplierPrices(
            [self::command('A-1', 6.0)],
            ['A-1' => $guid],
            new Guid(self::SUPPLIER),
            [self::ITEM_A => [self::stat(self::ITEM_A, self::OTHER_SUPPLIER, 5.0)]],
        );

        self::assertSame([], $merged);
        self::assertSame([], $matchedBySku);
        self::assertCount(1, $failures);
        self::assertSame('Supplier stat not found in Linnworks', $failures[0]->error);
        self::assertSame($guid, $failures[0]->stockItemId);
    }

    #[Test]
    public function build_api_failures_carries_the_error_and_any_known_stock_item(): void
    {
        $guid = new Guid(self::ITEM_A);

        $failures = CostPriceBySupplierTransformer::buildApiFailures(
            [self::command('A-1', 1.0), self::command('B-1', 1.0)],
            'Linnworks timed out',
            ['A-1' => $guid],
        );

        self::assertSame(['A-1', 'B-1'], \array_map(static fn(FailedCostPriceUpdateResult $f): string => $f->sku->value, $failures));
        self::assertSame(['Linnworks timed out', 'Linnworks timed out'], \array_column($failures, 'error'));
        self::assertSame($guid, $failures[0]->stockItemId);
        self::assertNull($failures[1]->stockItemId);
    }

    #[Test]
    public function build_succeeded_price_map_uses_last_price_per_sku_and_drops_failed_skus(): void
    {
        $result = new CostPriceUpdateResult(3, 2, [new FailedCostPriceUpdateResult(Sku::fromString('B-1'), 'boom')]);

        $map = CostPriceBySupplierTransformer::buildSucceededPriceMap(
            [self::command('A-1', 1.0), self::command('B-1', 2.0), self::command('A-1', 3.25)],
            $result,
        );

        self::assertSame(['A-1' => 3.25], $map);
    }

    #[Test]
    public function build_change_records_reports_only_real_price_changes_for_successful_skus(): void
    {
        $changedStat = self::stat(self::ITEM_A, self::SUPPLIER, 5.0);
        $unchangedStat = self::stat(self::ITEM_B, self::SUPPLIER, 4.0);
        $write = new LinnworksCostPriceWriteDTO(
            result: new CostPriceUpdateResult(4, 3, [new FailedCostPriceUpdateResult(Sku::fromString('F-1'), 'boom')]),
            skuToGuid: [],
            previousStatBySku: ['A-1' => $changedStat, 'B-1' => $unchangedStat, 'F-1' => $changedStat],
        );

        $changes = CostPriceBySupplierTransformer::buildChangeRecords(
            [
                self::command('B-1', 4.0),
                self::command('N-1', 8.0),
                self::command('F-1', 8.0),
                self::command('A-1', 6.0),
            ],
            $write,
        );

        self::assertCount(1, $changes);
        self::assertSame('A-1', $changes[0]->sku->value);
        self::assertSame(self::SUPPLIER, $changes[0]->supplierId->value);
        self::assertSame('Acme Supplies', $changes[0]->supplierName);
        self::assertSame(5.0, $changes[0]->oldPrice->toNet());
        self::assertSame(6.0, $changes[0]->newPrice->toNet());
    }

    #[Test]
    public function local_costs_are_those_of_the_named_supplier(): void
    {
        $costs = CostPriceBySupplierTransformer::localCosts('Acme Supplies', [
            'A-1' => [
                new ProductSupplier('Other Supplies', Money::exclusive(3.0), isDefault: true),
                new ProductSupplier('Acme Supplies', Money::exclusive(4.0), isDefault: false),
            ],
            'B-1' => [new ProductSupplier('Other Supplies', Money::exclusive(5.0), isDefault: true)],
        ]);

        self::assertSame(['A-1', 'B-1'], \array_keys($costs));
        self::assertSame(4.0, $costs['A-1']?->toNet());
        self::assertNull($costs['B-1']);
    }

    #[Test]
    public function partition_by_newer_cost_sets_aside_only_skus_whose_cost_is_neither_the_earlier_nor_the_queued_one(): void
    {
        $unchanged = self::command('A-1', 5.0);
        $alreadyApplied = self::command('B-1', 5.0);
        $overtaken = self::command('C-1', 5.0);

        [$current, $newer] = CostPriceBySupplierTransformer::partitionByNewerCost(
            [$unchanged, $alreadyApplied, $overtaken],
            new EarlierPrices(['A-1' => Money::exclusive(4.0), 'B-1' => Money::exclusive(4.0), 'C-1' => Money::exclusive(4.0)]),
            ['A-1' => Money::exclusive(4.0), 'B-1' => Money::exclusive(5.0), 'C-1' => Money::exclusive(6.0)],
        );

        self::assertSame([$unchanged, $alreadyApplied], $current);
        self::assertSame([$overtaken->sku], $newer);
    }

    private static function command(string $sku, float $net): UpdateCostPriceCommand
    {
        return new UpdateCostPriceCommand(Sku::fromString($sku), Money::exclusive($net));
    }

    private static function stat(string $stockItemId, string $supplierId, float $net): StockItemSupplierStat
    {
        return new StockItemSupplierStat(
            stockItemId: new Guid($stockItemId),
            stockItemIntId: null,
            supplierId: new Guid($supplierId),
            supplierName: 'Acme Supplies',
            code: null,
            supplierBarcode: null,
            purchasePrice: Money::exclusive($net),
            isDefault: true,
            leadTime: null,
            supplierCurrency: null,
            minPrice: null,
            maxPrice: null,
            averagePrice: null,
            averageLeadTime: null,
            supplierMinOrderQty: null,
            supplierPackSize: null,
        );
    }
}

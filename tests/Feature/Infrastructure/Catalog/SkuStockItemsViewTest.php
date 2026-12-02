<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Catalog;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversNothing]
final class SkuStockItemsViewTest extends TestCase
{
    use DatabaseTransactions;

    private const string SKU_PREFIX = 'SSI-TEST-';

    #[Test]
    public function a_sku_resolves_to_its_stock_item_and_default_supplier_cost(): void
    {
        $item = $this->stockItem('A');
        $this->supplier($item, 5);

        $this->assertSame([[$item, '5.0000']], $this->rowsFor('A'));
    }

    #[Test]
    public function the_default_supplier_price_wins_over_a_non_default_one(): void
    {
        $item = $this->stockItem('A2');
        $this->supplier($item, 3, isDefault: false, supplierId: 'S-other');
        $this->supplier($item, 7);

        $this->assertSame([[$item, '7.0000']], $this->rowsFor('A2'));
    }

    #[Test]
    public function a_zero_default_supplier_price_gives_a_null_cost_whatever_the_stock_item_price_is(): void
    {
        $item = $this->stockItem('A3', purchasePrice: 4);
        $this->supplier($item, 0);

        $this->assertSame([[$item, null]], $this->rowsFor('A3'));
    }

    #[Test]
    public function a_blank_item_number_has_no_row(): void
    {
        $this->stockItem('');
        $this->stockItem('   ');
        $this->stockItem("\t");

        $this->assertSame(0, DB::table('catalog.sku_stock_items')->whereRaw("sku !~ '\\S'")->count());
    }

    #[Test]
    public function a_stock_item_that_is_not_logically_deleted_wins_a_shared_item_number(): void
    {
        $this->stockItem('B', deleted: true, linnworksCreatedAt: '2026-06-01');
        $live = $this->stockItem('B', linnworksCreatedAt: '2026-01-01');

        $this->assertSame([[$live, null]], $this->rowsFor('B'));
    }

    #[Test]
    public function an_older_active_stock_item_beats_a_newer_archived_one(): void
    {
        $this->stockItem('B2', archived: true, linnworksCreatedAt: '2026-06-01');
        $active = $this->stockItem('B2', linnworksCreatedAt: '2026-01-01');

        $this->assertSame([[$active, null]], $this->rowsFor('B2'));
    }

    #[Test]
    public function two_live_stock_items_sharing_an_item_number_give_one_row(): void
    {
        $this->stockItem('D');
        $this->stockItem('D');

        $this->assertCount(1, $this->rowsFor('D'));
    }

    #[Test]
    public function a_stock_item_without_suppliers_keeps_its_row_with_a_null_cost(): void
    {
        $item = $this->stockItem('C');

        $this->assertSame([[$item, null]], $this->rowsFor('C'));
    }

    #[Test]
    public function two_default_supplier_rows_give_one_row(): void
    {
        $item = $this->stockItem('E');
        $this->supplier($item, 5, supplierId: 'S-1');
        $this->supplier($item, 6, supplierId: 'S-2');

        $this->assertSame([[$item, '5.0000']], $this->rowsFor('E'));
    }

    #[Test]
    public function a_non_gbp_default_supplier_gives_a_null_cost(): void
    {
        $item = $this->stockItem('F');
        $this->supplier($item, 8, currency: 'USD');

        $this->assertSame([[$item, null]], $this->rowsFor('F'));
    }

    #[Test]
    public function a_gbp_default_supplier_keeps_its_cost(): void
    {
        $item = $this->stockItem('G');
        $this->supplier($item, 9, currency: 'GBP');

        $this->assertSame([[$item, '9.0000']], $this->rowsFor('G'));
    }

    /**
     * @return list<array{string, string|null}>
     */
    private function rowsFor(string $sku): array
    {
        return \array_map(
            static fn(object $row): array => [(string) $row->stock_item_id, $row->default_supplier_cost === null ? null : (string) $row->default_supplier_cost],
            DB::select('SELECT stock_item_id, default_supplier_cost FROM catalog.sku_stock_items WHERE sku = ?', [self::SKU_PREFIX . $sku]),
        );
    }

    private function stockItem(string $sku, float $purchasePrice = 0, bool $deleted = false, ?string $linnworksCreatedAt = null, bool $archived = false): string
    {
        $stockItemId = (string) Str::uuid();
        $itemNumber = \mb_trim($sku) === '' ? $sku : self::SKU_PREFIX . $sku;

        DB::table('linnworks.stock_items')->insert([
            'stock_item_id' => $stockItemId,
            'item_number' => $itemNumber,
            'item_title' => 'Test item',
            'purchase_price' => $purchasePrice,
            'is_logically_deleted' => $deleted,
            'is_archived' => $archived,
            'linnworks_created_at' => $linnworksCreatedAt,
            'created_at' => \now(),
            'updated_at' => \now(),
        ]);

        return $stockItemId;
    }

    private function supplier(string $stockItemId, float $price, bool $isDefault = true, string $supplierId = 'S-default', ?string $currency = null): void
    {
        DB::table('linnworks.stock_item_suppliers')->insert([
            'id' => (string) Str::uuid(),
            'stock_item_id' => $stockItemId,
            'supplier_id' => $supplierId,
            'supplier_name' => 'Test supplier',
            'purchase_price' => $price,
            'is_default' => $isDefault,
            'supplier_currency' => $currency,
        ]);
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Catalog\Queries\ProductList;

use App\Infrastructure\Catalog\Queries\ProductList\ProductListSql;
use Illuminate\Support\Facades\DB;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(ProductListSql::class)]
final class ProductListSqlInputsTest extends TestCase
{
    /** Captured from the single-statement query that catalog.product_list_* replaced; the fingerprint hashes this text. */
    private const string EXPECTED_INPUTS = __DIR__ . '/Fixtures/product-list-inputs.txt';

    private const int BASE = 2147480500;

    private const string FIXED_TIME = '2026-10-01 09:30:00+00';

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        // intentional: no DB trait — under --parallel it swaps to a per-worker database; a plain transaction keeps the fixtures private
        DB::beginTransaction();
        DB::statement("SET LOCAL TIME ZONE 'UTC'");
        $this->insertFixtures();
    }

    #[Override]
    protected function tearDown(): void
    {
        DB::rollBack();

        parent::tearDown();
    }

    #[Test]
    public function the_inputs_text_of_each_product_is_unchanged(): void
    {
        self::assertSame(\file_get_contents(self::EXPECTED_INPUTS), \implode("\n", $this->inputs()) . "\n");
    }

    /** @return list<string> */
    private function inputs(): array
    {
        $page = DB::table('catalog.products_view')
            ->whereBetween('external_id', [self::BASE, self::BASE + 99])
            ->orderBy('external_id')
            ->select(ProductListSql::PAGE_COLUMNS)
            ->selectRaw('row_number() over (order by external_id) as page_pos')
            ->selectRaw('count(*) over () as page_total');
        [$sql, $bindings] = ProductListSql::freshRows($page, 'salt');

        return \array_map(static fn(object $row): string => (string) $row->inputs, \array_values(DB::select($sql, $bindings)));
    }

    private function insertFixtures(): void
    {
        $this->insertProduct(0, 'PLI-P0');
        $this->insertProduct(1, 'PLI-P1');
        $this->insertProduct(2, null);

        $this->insertVariation(1, 1, 'PLI-V1');
        $this->insertVariation(0, 1, 'PLI-V0');
        $this->insertVariation(2, 1, null);
        $this->insertVariation(3, 2, 'PLI-V3');

        $this->insertStockItem(0, 'PLI-P0');
        $this->insertStockItem(1, 'PLI-V0');
        $this->insertSupplier(1, 0, 'Default supplier', true);
        $this->insertSupplier(2, 0, 'Other supplier', false);
        $this->insertSupplier(3, 1, 'Not the default', false);

        foreach (['PLI-P0' => '150.00', 'PLI-V0' => '99.50'] as $sku => $rrp) {
            DB::table('catalog.product_extra_data')->insert(['sku' => $sku, 'rrp' => $rrp, 'created_at' => self::FIXED_TIME, 'updated_at' => self::FIXED_TIME]);
        }
    }

    private function insertProduct(int $n, ?string $sku): void
    {
        DB::table('shopwired.products')->insert([
            'id' => self::uuid($n),
            'external_id' => self::BASE + $n,
            'sku' => $sku,
            'title' => "Inputs fixture {$n}",
            'slug' => "inputs-fixture-{$n}",
            'url' => "/inputs-fixture-{$n}",
            'price' => '120.00',
            'stock' => 4,
            'is_active' => true,
            'vat_exclusive' => false,
            'category_ids' => '[]',
            'images' => '[]',
            'custom_fields' => '{}',
            'filters' => '{}',
            'shopwired_created_at' => self::FIXED_TIME,
            'shopwired_updated_at' => self::FIXED_TIME,
            'created_at' => self::FIXED_TIME,
            'updated_at' => self::FIXED_TIME,
        ]);
    }

    private function insertVariation(int $n, int $product, ?string $sku): void
    {
        DB::table('shopwired.product_variations')->insert([
            'id' => self::uuid(100 + $n),
            'product_id' => self::uuid($product),
            'product_external_id' => self::BASE + $product,
            'external_id' => self::BASE + 100 + $n,
            'sku' => $sku,
            'price' => '85.00',
            'sale_price' => $n === 0 ? '60.00' : null,
            'stock' => 3,
            'weight' => '1.250',
            'gtin' => "501234567890{$n}",
            'mpn' => "MPN-{$n}",
            'image_index' => $n,
            'options' => \json_encode([['option_id' => 1, 'option_name' => 'Colour', 'value_id' => $n, 'value_name' => "Shade {$n}"]]),
            'created_at' => self::FIXED_TIME,
            'updated_at' => self::FIXED_TIME,
        ]);
    }

    private function insertStockItem(int $n, string $sku): void
    {
        DB::table('linnworks.stock_items')->insert([
            'id' => self::uuid(200 + $n),
            'stock_item_id' => self::uuid(200 + $n),
            'item_number' => $sku,
            'item_title' => "Inputs stock item {$n}",
            'barcode' => "BAR-{$n}",
            'quantity' => 7,
            'available' => 5,
            'in_order' => 2,
            'due' => 1,
            'minimum_level' => 3,
            'weight' => '2.5',
            'weight_unit' => 'kg',
            'height' => '10',
            'width' => '20',
            'depth' => '30',
            'is_composite' => false,
            'category_name' => 'Kitchen',
            'jit' => true,
            'created_at' => self::FIXED_TIME,
            'updated_at' => self::FIXED_TIME,
        ]);
    }

    private function insertSupplier(int $n, int $stockItem, string $name, bool $isDefault): void
    {
        DB::table('linnworks.stock_item_suppliers')->insert([
            'id' => self::uuid(300 + $n),
            'stock_item_id' => self::uuid(200 + $stockItem),
            'supplier_id' => self::uuid(400 + $n),
            'supplier_name' => $name,
            'code' => "CODE-{$n}",
            'supplier_barcode' => "SUP-{$n}",
            'purchase_price' => '30.00',
            'is_default' => $isDefault,
            'lead_time' => 4,
            'min_price' => '28.00',
            'max_price' => '32.00',
            'average_price' => '30.50',
            'average_lead_time' => '4.5',
            'supplier_min_order_qty' => 6,
            'supplier_pack_size' => 12,
            'created_at' => self::FIXED_TIME,
            'updated_at' => self::FIXED_TIME,
        ]);
    }

    private static function uuid(int $n): string
    {
        return \sprintf('%08x-0000-4000-8000-%012x', self::BASE, $n);
    }
}

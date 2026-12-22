<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Mixpanel\LookupTables;

use App\Infrastructure\Mixpanel\LookupTables\ProductLookupTableProvider;
use Illuminate\Support\Facades\DB;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(ProductLookupTableProvider::class)]
final class ProductLookupTableProviderTest extends TestCase
{
    private const int BASE = 2147480300;

    private const string FIXED_TIME = '2026-10-01 09:30:00+00';

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        // intentional: no DB trait — under --parallel it swaps to a per-worker database; a plain transaction keeps the fixtures private
        DB::beginTransaction();
    }

    #[Override]
    protected function tearDown(): void
    {
        DB::rollBack();

        parent::tearDown();
    }

    #[Test]
    public function each_sku_has_one_row_naming_its_product_category_and_default_supplier(): void
    {
        $this->insertProduct(0, 'PLT-A', 'Plain product');
        $this->insertProduct(1, null, 'Product with variations');
        $this->insertVariation(0, 1, 'PLT-B');
        $this->insertVariation(1, 1, '');
        $this->insertVariation(2, 1, 'PLT-D');
        $this->insertStockItem(0, 'PLT-A', 'Linnworks title A', 'Kitchen');
        $this->insertSupplier(0, 'Other supplier', false);
        $this->insertSupplier(0, 'Zeta', true);
        $this->insertSupplier(0, 'Alpha', true);
        $this->insertStockItem(1, 'PLT-B', 'Linnworks title B', 'Bedroom');
        $this->insertSupplier(1, 'Beta', true);
        $this->insertStockItem(2, 'PLT-C', 'Only in Linnworks', 'Bathroom');
        $this->insertSupplier(2, 'Gamma', true);

        self::assertSame([
            ['PLT-A', (string) self::BASE, 'Plain product', 'Kitchen', 'Alpha'],
            ['PLT-B', (string) (self::BASE + 1), 'Product with variations', 'Bedroom', 'Beta'],
            ['PLT-C', 'PLT-C', 'Only in Linnworks', 'Bathroom', 'Gamma'],
            ['PLT-D', (string) (self::BASE + 1), 'Product with variations', '', ''],
        ], $this->fixtureRows());
    }

    /** @return list<list<string>> */
    private function fixtureRows(): array
    {
        return \array_values(\array_filter(
            $this->app->make(ProductLookupTableProvider::class)->fetchRows(),
            static fn(array $row): bool => $row[0] === '' || \str_starts_with($row[0], 'PLT-'),
        ));
    }

    private function insertProduct(int $n, ?string $sku, string $title): void
    {
        DB::table('shopwired.products')->insert([
            'id' => self::uuid($n),
            'external_id' => self::BASE + $n,
            'sku' => $sku,
            'title' => $title,
            'slug' => "lookup-fixture-{$n}",
            'url' => "/lookup-fixture-{$n}",
            'price' => '10.00',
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

    private function insertVariation(int $n, int $product, string $sku): void
    {
        DB::table('shopwired.product_variations')->insert([
            'product_id' => self::uuid($product),
            'product_external_id' => self::BASE + $product,
            'external_id' => self::BASE + 100 + $n,
            'sku' => $sku,
            'stock' => 0,
            'options' => '[]',
            'created_at' => self::FIXED_TIME,
            'updated_at' => self::FIXED_TIME,
        ]);
    }

    private function insertStockItem(int $n, string $sku, string $title, string $category): void
    {
        DB::table('linnworks.stock_items')->insert([
            'stock_item_id' => self::uuid(200 + $n),
            'item_number' => $sku,
            'item_title' => $title,
            'category_name' => $category,
            'created_at' => self::FIXED_TIME,
            'updated_at' => self::FIXED_TIME,
        ]);
    }

    private function insertSupplier(int $stockItem, string $name, bool $isDefault): void
    {
        DB::table('linnworks.stock_item_suppliers')->insert([
            'id' => DB::raw('gen_random_uuid()'),
            'stock_item_id' => self::uuid(200 + $stockItem),
            'supplier_id' => DB::raw('gen_random_uuid()'),
            'supplier_name' => $name,
            'is_default' => $isDefault,
        ]);
    }

    private static function uuid(int $n): string
    {
        return \sprintf('%08x-0000-4000-8000-%012x', self::BASE, $n);
    }
}

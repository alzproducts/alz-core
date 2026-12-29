<?php

declare(strict_types=1);

namespace Tests\Integration\Catalog;

use App\Infrastructure\Catalog\Product\Mappers\ProductSortFieldMapper;
use Illuminate\Support\Facades\DB;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Concerns\AuthenticatesAsApprovedUser;
use Tests\TestCase;

#[CoversClass(ProductSortFieldMapper::class)]
final class ProductListEffectiveSortTest extends TestCase
{
    use AuthenticatesAsApprovedUser;

    private const int ID_BASE = 2147481200;

    private const int CATEGORY_EXTERNAL_ID = self::ID_BASE + 99;

    private const int VARIATION_EXTERNAL_ID_BASE = self::ID_BASE + 50;

    private const string PRODUCTS_PATH = '/api/products';

    private const string VARIATIONS_PATH = '/api/products/variations';

    private const string SKU_PREFIX = 'GUARD-DISPLAYED-SORT-';

    private const int SIMPLE = self::ID_BASE + 1;

    private const int UNIFORM_VARIATIONS = self::ID_BASE + 2;

    private const int VARIATION_ON_SALE = self::ID_BASE + 3;

    private const int NO_COST = self::ID_BASE + 4;

    private const int VAT_EXCLUSIVE_VARIATIONS = self::ID_BASE + 5;

    private const int PENNY_ROUNDED_MARGIN = self::ID_BASE + 6;

    private const int MASTER_COST_ONLY_BLOCKS_MARGIN = self::ID_BASE + 7;

    private int $nextVariation = 0;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        // intentional: no DB trait — the isolation level must be set before the transaction's first query
        DB::beginTransaction();
        DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');

        $this->insertCategory();
        $this->insertProducts();
        $this->asApprovedUser();
    }

    #[Override]
    protected function tearDown(): void
    {
        DB::rollBack();

        parent::tearDown();
    }

    /**
     * @param list<int> $expectedIds
     * @param list<float> $expectedValues
     */
    #[Test]
    #[DataProvider('sortFields')]
    public function each_sort_orders_products_by_the_value_the_response_displays(
        string $sortBy,
        string $responseKey,
        array $expectedIds,
        array $expectedValues,
    ): void {
        $ascending = $this->listed($sortBy, 'asc');

        self::assertSame($expectedIds, \array_column($ascending, 'id'));
        self::assertSame($expectedValues, self::displayed($ascending, $responseKey));

        $descending = $this->listed($sortBy, 'desc');

        self::assertSame(\array_reverse($expectedIds), \array_column($descending, 'id'));
        self::assertSame(\array_reverse($expectedValues), self::displayed($descending, $responseKey));
    }

    /** @return iterable<string, array{string, string, list<int>, list<float>}> */
    public static function sortFields(): iterable
    {
        yield 'price' => ['price', 'price', [
            self::SIMPLE, self::PENNY_ROUNDED_MARGIN, self::NO_COST, self::VAT_EXCLUSIVE_VARIATIONS,
            self::UNIFORM_VARIATIONS, self::VARIATION_ON_SALE, self::MASTER_COST_ONLY_BLOCKS_MARGIN,
        ], [1.5, 9.99, 20.0, 40.0, 45.0, 50.0, 70.0]];

        yield 'effective price' => ['effective_price', 'effective_price', [
            self::SIMPLE, self::PENNY_ROUNDED_MARGIN, self::VAT_EXCLUSIVE_VARIATIONS, self::NO_COST,
            self::VARIATION_ON_SALE, self::UNIFORM_VARIATIONS, self::MASTER_COST_ONLY_BLOCKS_MARGIN,
        ], [1.5, 9.99, 10.0, 20.0, 30.0, 45.0, 70.0]];

        yield 'stock' => ['stock', 'stock.aggregate_available', [
            self::VAT_EXCLUSIVE_VARIATIONS, self::VARIATION_ON_SALE, self::PENNY_ROUNDED_MARGIN, self::SIMPLE,
            self::UNIFORM_VARIATIONS, self::NO_COST, self::MASTER_COST_ONLY_BLOCKS_MARGIN,
        ], [1.0, 2.0, 4.0, 8.0, 12.0, 30.0, 40.0]];
    }

    #[Test]
    public function products_without_a_margin_sort_last_in_both_directions(): void
    {
        $products = $this->listed('profit_margin', 'asc');

        self::assertSame(
            [self::UNIFORM_VARIATIONS, self::VAT_EXCLUSIVE_VARIATIONS, self::SIMPLE, self::PENNY_ROUNDED_MARGIN],
            \array_slice(\array_column($products, 'id'), 0, 4),
        );
        self::assertSame([20.0, 30.0, 60.0, 60.02, null, null, null], self::displayed($products, 'profit_margin'));
        self::assertSame(
            [60.02, 60.0, 30.0, 20.0, null, null, null],
            self::displayed($this->listed('profit_margin', 'desc'), 'profit_margin'),
        );
    }

    #[Test]
    public function variations_without_a_margin_sort_last_in_both_directions(): void
    {
        $this->insertVariationsWithoutCost();

        self::assertSame(
            [20.0, 20.0, 30.0, 59.96, 60.0, 76.0, 82.86, null, null, null],
            self::displayed($this->listed('profit_margin', 'asc', path: self::VARIATIONS_PATH), 'profit_margin'),
        );
        self::assertSame(
            [82.86, 76.0, 60.0, 59.96, 30.0, 20.0, 20.0, null, null, null],
            self::displayed($this->listed('profit_margin', 'desc', path: self::VARIATIONS_PATH), 'profit_margin'),
        );
    }

    #[Test]
    #[DataProvider('listPaths')]
    public function margin_sort_pages_do_not_repeat_or_skip_rows(string $path, int $expectedRows): void
    {
        $this->insertVariationsWithoutCost();
        $whole = \array_column($this->listed('profit_margin', 'desc', path: $path), 'id');

        $paged = [];
        for ($page = 1; $page <= \intdiv($expectedRows + 1, 2); $page++) {
            $rows = $this->listed('profit_margin', 'desc', ['per_page' => 2, 'page' => $page], $path);
            $paged = [...$paged, ...\array_column($rows, 'id')];
        }

        self::assertCount($expectedRows, \array_unique($paged));
        self::assertSame($whole, $paged);
    }

    /** @return iterable<string, array{string, int}> */
    public static function listPaths(): iterable
    {
        yield 'products' => [self::PRODUCTS_PATH, 7];
        yield 'variations' => [self::VARIATIONS_PATH, 10];
    }

    #[Test]
    public function a_product_without_any_cost_has_a_null_margin_in_the_sort_column(): void
    {
        $row = DB::selectOne(
            'SELECT displayed_profit_margin FROM catalog.products_view WHERE external_id = ?',
            [self::NO_COST],
        );

        self::assertIsObject($row);
        self::assertNull($row->displayed_profit_margin);
    }

    /**
     * @param array<string, int> $paging
     *
     * @return list<array<string, mixed>>
     */
    private function listed(string $sortBy, string $direction, array $paging = [], string $path = self::PRODUCTS_PATH): array
    {
        $response = $this->getJson($path . '?' . \http_build_query([
            'category_id' => self::CATEGORY_EXTERNAL_ID,
            'sort_by' => $sortBy,
            'sort_direction' => $direction,
            ...($path === self::PRODUCTS_PATH ? ['include' => 'stock'] : []),
            ...$paging,
        ]));
        $response->assertOk();

        /** @var list<array<string, mixed>> */
        return $response->json('data');
    }

    /**
     * @param list<array<string, mixed>> $products
     *
     * @return list<float|null>
     */
    private static function displayed(array $products, string $key): array
    {
        return \array_map(static function (array $product) use ($key): ?float {
            $value = \data_get($product, $key);
            self::assertTrue($value === null || \is_int($value) || \is_float($value));

            return $value === null ? null : (float) $value;
        }, $products);
    }

    private function insertProducts(): void
    {
        $this->insertProduct(self::SIMPLE, ['price' => '1.50', 'stock' => 99]);
        $this->insertStockItem(self::sku(self::SIMPLE), available: 8, cost: '0.50');

        $uniform = $this->insertProduct(self::UNIFORM_VARIATIONS, ['price' => '0']);
        $this->insertVariation($uniform, self::UNIFORM_VARIATIONS, '45.00', null, available: 5, cost: '30.00');
        $this->insertVariation($uniform, self::UNIFORM_VARIATIONS, '45.00', null, available: 7, cost: '30.00');

        $onSale = $this->insertProduct(self::VARIATION_ON_SALE, ['price' => '0', 'stock' => 500]);
        $this->insertVariation($onSale, self::VARIATION_ON_SALE, '60.00', '30.00', available: 2, cost: '10.00');
        $this->insertVariation($onSale, self::VARIATION_ON_SALE, '50.00', null, available: -4, cost: '10.00');

        $this->insertProduct(self::NO_COST, ['price' => '20.00', 'stock' => 30]);

        $vatExclusive = $this->insertProduct(self::VAT_EXCLUSIVE_VARIATIONS, ['price' => '0', 'vat_exclusive' => true]);
        $this->insertVariation($vatExclusive, self::VAT_EXCLUSIVE_VARIATIONS, '40.00', '10.00', available: 1, cost: '7.00');

        $rounded = $this->insertProduct(self::PENNY_ROUNDED_MARGIN, ['price' => '0']);
        $this->insertVariation($rounded, self::PENNY_ROUNDED_MARGIN, '9.99', null, available: 4, cost: '3.3330');

        $masterCost = $this->insertProduct(self::MASTER_COST_ONLY_BLOCKS_MARGIN, ['price' => '0']);
        $this->insertStockItem(self::sku(self::MASTER_COST_ONLY_BLOCKS_MARGIN), available: 0, cost: '5.00');
        $this->insertVariation($masterCost, self::MASTER_COST_ONLY_BLOCKS_MARGIN, '70.00', null, available: 40, cost: '10.00');
    }

    private function insertVariationsWithoutCost(): void
    {
        $parent = DB::table('shopwired.products')->where('external_id', self::NO_COST)->value('id');
        self::assertIsString($parent);

        foreach (['20.00', '21.00', '22.00'] as $price) {
            $this->insertVariation($parent, self::NO_COST, $price, null, available: 0, cost: null);
        }
    }

    private static function sku(int $externalId): string
    {
        return self::SKU_PREFIX . $externalId;
    }

    /** @param array<string, mixed> $overrides */
    private function insertProduct(int $externalId, array $overrides): string
    {
        $now = \now();
        $id = DB::table('shopwired.products')->insertGetId([
            'external_id' => $externalId,
            'sku' => self::sku($externalId),
            'title' => 'Displayed sort fixture',
            'slug' => 'guard-displayed-sort-' . $externalId,
            'url' => '/guard-displayed-sort-' . $externalId,
            'stock' => 0,
            'is_active' => true,
            'vat_exclusive' => false,
            'category_ids' => \json_encode([self::CATEGORY_EXTERNAL_ID]),
            'images' => \json_encode([]),
            'custom_fields' => \json_encode((object) []),
            'filters' => \json_encode((object) []),
            'shopwired_created_at' => $now,
            'shopwired_updated_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
            ...$overrides,
        ]);
        \assert(\is_string($id));

        return $id;
    }

    private function insertVariation(string $productId, int $productExternalId, string $price, ?string $salePrice, int $available, ?string $cost): void
    {
        $now = \now();
        $externalId = self::VARIATION_EXTERNAL_ID_BASE + $this->nextVariation++;
        DB::table('shopwired.product_variations')->insert([
            'product_id' => $productId,
            'product_external_id' => $productExternalId,
            'external_id' => $externalId,
            'sku' => self::sku($externalId),
            'price' => $price,
            'sale_price' => $salePrice,
            'stock' => 0,
            'options' => \json_encode([]),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        if ($cost !== null) {
            $this->insertStockItem(self::sku($externalId), $available, $cost);
        }
    }

    private function insertStockItem(string $sku, int $available, string $cost): void
    {
        $now = \now();
        $stockItemId = \fake()->uuid();
        DB::table('linnworks.stock_items')->insert([
            'stock_item_id' => $stockItemId,
            'item_number' => $sku,
            'item_title' => 'Displayed sort fixture',
            'quantity' => $available + 100,
            'available' => $available,
            'in_order' => 0,
            'due' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('linnworks.stock_item_suppliers')->insert([
            'id' => \fake()->uuid(),
            'stock_item_id' => $stockItemId,
            'supplier_id' => \fake()->uuid(),
            'supplier_name' => 'Displayed sort supplier',
            'purchase_price' => $cost,
            'is_default' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private function insertCategory(): void
    {
        $now = \now();
        DB::table('shopwired.categories')->insert([
            'external_id' => self::CATEGORY_EXTERNAL_ID,
            'shopwired_created_at' => $now,
            'title' => 'Displayed sort fixture category',
            'slug' => 'guard-displayed-sort-category',
            'url' => '/guard-displayed-sort-category',
            'active' => true,
            'featured' => false,
            'trade_only' => false,
            'sort_order' => 0,
            'meta_no_index' => false,
            'parent_ids' => \json_encode([]),
            'custom_fields' => \json_encode(['is_main_category' => true]),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }
}

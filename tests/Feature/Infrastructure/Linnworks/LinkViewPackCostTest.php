<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Linnworks;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Concerns\SeedsRelatedLinnworksOrders;
use Tests\TestCase;

/** Pack P holds one A and two B; pack Q holds one A; pack R holds one A and one B. */
#[CoversNothing]
final class LinkViewPackCostTest extends TestCase
{
    use DatabaseTransactions;
    use SeedsRelatedLinnworksOrders;

    private const int ORDER = 2_140_000_001;

    private const int OTHER_ORDER = 2_140_000_002;

    private const string PLACED_AT = '2026-10-15 10:00:00+00';

    private const string PART_SUPPLIER = 'linnworks_despatch_and_default_supplier';

    private int $nextNumOrderId = 950_000_000;

    /** @var array<string, string> stock item id by SKU */
    private array $stock = [];

    private string $linnworks;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['PACK-P', 'PACK-Q', 'PACK-R', 'COMP-A', 'COMP-B'] as $sku) {
            $this->stock[$sku] = $this->stockItem($sku);
        }
        $this->definition('PACK-P', 'COMP-A', 1);
        $this->definition('PACK-P', 'COMP-B', 2);
        $this->definition('PACK-Q', 'COMP-A', 1);
        $this->definition('PACK-R', 'COMP-A', 1);
        $this->definition('PACK-R', 'COMP-B', 1);
        $this->shopwiredOrder(self::ORDER, 5_140_001, placedAt: self::PLACED_AT);
        $this->linnworks = $this->linnworksOrder((string) self::ORDER, 'A5140001');
    }

    #[Test]
    public function a_pack_sent_as_loose_lines_costs_the_sum_of_its_components(): void
    {
        $pack = $this->shopwiredLine(self::ORDER, 'PACK-P');
        $this->despatch('COMP-A', '4.0000');
        $this->despatch('COMP-B', '3.0000', 2);

        $this->assertSame('10.0000', $this->cost($pack));
    }

    #[Test]
    public function a_zero_cost_pack_line_beside_its_components_still_costs_from_them(): void
    {
        $pack = $this->shopwiredLine(self::ORDER, 'PACK-P');
        $this->despatch('PACK-P', '0.0000');
        $this->despatch('COMP-A', '4.0000');
        $this->despatch('COMP-B', '3.0000', 2);

        $this->assertSame('10.0000', $this->cost($pack));
    }

    #[Test]
    public function a_pack_line_with_child_lines_costs_from_the_children_not_the_definition(): void
    {
        $pack = $this->shopwiredLine(self::ORDER, 'PACK-P');
        $packRow = $this->despatch('PACK-P', '0.0000');
        $this->despatch('COMP-A', '5.0000', parentRowId: $packRow);
        $this->despatch('COMP-B', '1.0000', 2, $packRow);
        $this->despatch('COMP-A', '4.0000');
        $this->despatch('COMP-B', '3.0000', 2);

        $this->assertSame('7.0000', $this->cost($pack));
    }

    #[Test]
    public function a_costed_pack_line_keeps_its_own_cost(): void
    {
        $pack = $this->shopwiredLine(self::ORDER, 'PACK-P');
        $this->despatch('PACK-P', '9.0000');
        $this->despatch('COMP-A', '4.0000');
        $this->despatch('COMP-B', '3.0000', 2);

        $this->assertSame('9.0000', $this->cost($pack));
    }

    #[Test]
    public function a_pack_and_a_separately_sold_component_each_take_their_own_unit(): void
    {
        $pack = $this->shopwiredLine(self::ORDER, 'PACK-Q');
        $separate = $this->shopwiredLine(self::ORDER, 'COMP-A');
        $this->despatch('COMP-A', '4.0000', 2);

        $this->assertSame('4.0000', $this->cost($pack));
        $this->assertSame('4.0000', $this->cost($separate));
    }

    #[Test]
    public function a_component_unit_sold_separately_is_not_spare_for_the_pack(): void
    {
        $pack = $this->shopwiredLine(self::ORDER, 'PACK-Q');
        $separate = $this->shopwiredLine(self::ORDER, 'COMP-A');
        $this->despatch('COMP-A', '4.0000');

        $this->assertNull($this->cost($pack));
        $this->assertSame('4.0000', $this->cost($separate));
    }

    #[Test]
    public function a_pack_missing_or_short_of_a_component_has_no_cost(): void
    {
        $pack = $this->shopwiredLine(self::ORDER, 'PACK-P');
        $this->despatch('COMP-A', '4.0000');
        $this->assertNull($this->cost($pack));

        $this->despatch('COMP-B', '3.0000');
        $this->assertNull($this->cost($pack));

        $this->despatch('COMP-B', '3.0000');
        $this->assertSame('10.0000', $this->cost($pack));
    }

    #[Test]
    public function a_pack_with_an_uncosted_component_has_no_cost(): void
    {
        $pack = $this->shopwiredLine(self::ORDER, 'PACK-P');
        $this->despatch('COMP-A', '4.0000');
        $this->despatch('COMP-B', '0.0000', 2);

        $this->assertNull($this->cost($pack));
    }

    #[Test]
    public function uncosted_units_do_not_cover_a_packs_need(): void
    {
        $pack = $this->shopwiredLine(self::ORDER, 'PACK-P');
        $this->despatch('COMP-A', '4.0000');
        $this->despatch('COMP-B', '3.0000');
        $this->despatch('COMP-B', '0.0000');

        $this->assertNull($this->cost($pack));
    }

    #[Test]
    public function several_packs_on_a_line_need_components_for_each(): void
    {
        $pack = $this->shopwiredLine(self::ORDER, 'PACK-P', 2);
        $this->despatch('COMP-A', '4.0000', 2);
        $this->despatch('COMP-B', '3.0000', 3);
        $this->assertNull($this->cost($pack));

        $this->despatch('COMP-B', '3.0000');
        $this->assertSame('10.0000', $this->cost($pack));
    }

    #[Test]
    public function two_packs_sharing_a_component_never_claim_the_same_unit(): void
    {
        $lines = [$this->shopwiredLine(self::ORDER, 'PACK-P'), $this->shopwiredLine(self::ORDER, 'PACK-Q')];
        $this->despatch('COMP-A', '4.0000');
        $this->despatch('COMP-B', '3.0000', 2);
        $this->assertCount(1, \array_filter([$this->cost($lines[0]), $this->cost($lines[1])]));

        $this->despatch('COMP-A', '4.0000');
        $this->assertSame(['10.0000', '4.0000'], [$this->cost($lines[0]), $this->cost($lines[1])]);
    }

    #[Test]
    public function a_unit_another_sale_brought_into_a_merged_order_is_not_spare(): void
    {
        $this->shopwiredOrder(self::OTHER_ORDER, 5_140_002, placedAt: '2026-11-20 10:00:00+00');
        $other = $this->linnworksOrder((string) self::OTHER_ORDER, 'A5140002');
        $merged = $this->linnworksOrder(null, 'MERGED');
        $this->relation(self::MERGE, $merged, $this->linnworks);
        $this->relation(self::MERGE, $merged, $other);
        $pack = $this->shopwiredLine(self::ORDER, 'PACK-Q');
        $separate = $this->shopwiredLine(self::OTHER_ORDER, 'COMP-A');
        $this->despatch('COMP-A', '4.0000', order: $other);
        $this->despatch('COMP-A', '4.0000', order: $merged);
        $this->assertNull($this->cost($pack));
        $this->assertSame('4.0000', $this->cost($separate));

        $this->despatch('COMP-A', '4.0000', order: $merged);
        $this->assertSame('4.0000', $this->cost($pack));
        $this->assertSame('4.0000', $this->cost($separate));
    }

    #[Test]
    public function components_split_across_two_linnworks_orders_cost_the_pack(): void
    {
        $piece = $this->linnworksOrder((string) self::ORDER, 'A5140001');
        $this->relation(self::SPLIT, $this->linnworks, $piece);
        $pack = $this->shopwiredLine(self::ORDER, 'PACK-P');
        $this->despatch('COMP-A', '4.0000');
        $this->despatch('COMP-B', '3.0000', 2, order: $piece);

        $this->assertSame('10.0000', $this->cost($pack));
    }

    #[Test]
    public function a_sku_without_a_definition_stays_uncosted(): void
    {
        $this->stock['PLAIN'] = $this->stockItem('PLAIN');
        $plain = $this->shopwiredLine(self::ORDER, 'PLAIN');
        $this->despatch('COMP-A', '4.0000');

        $this->assertNull($this->cost($plain));
    }

    #[Test]
    public function the_component_cost_outranks_the_packs_default_supplier_cost(): void
    {
        $pack = $this->shopwiredLine(self::ORDER, 'PACK-Q');
        $this->supplierCost('PACK-Q', '20.0000');
        $this->assertSame(['20.0000', 'default_supplier'], $this->lineCost($pack));

        $this->despatch('COMP-A', '4.0000');
        $this->assertSame(['4.0000', 'linnworks_despatch'], $this->lineCost($pack));
    }

    #[Test]
    public function a_component_with_no_line_costs_its_default_supplier_cost(): void
    {
        $this->supplierCost('PACK-R', '20.0000');
        $this->supplierCost('COMP-B', '3.0000');
        $pack = $this->shopwiredLine(self::ORDER, 'PACK-R');
        $this->despatch('COMP-A', '4.0000');

        $this->assertSame(['7.0000', self::PART_SUPPLIER], $this->lineCost($pack));
        $this->assertNull($this->cost($pack));
    }

    #[Test]
    public function a_component_with_no_line_and_no_supplier_cost_leaves_the_pack_to_its_own_supplier_cost(): void
    {
        $pack = $this->shopwiredLine(self::ORDER, 'PACK-R');
        $this->despatch('COMP-A', '4.0000');
        $this->assertSame([null, null], $this->lineCost($pack));

        $this->supplierCost('PACK-R', '20.0000');
        $this->assertSame(['20.0000', 'default_supplier'], $this->lineCost($pack));
    }

    #[Test]
    public function a_component_short_of_units_costs_all_its_units_at_supplier_cost(): void
    {
        $this->supplierCost('COMP-B', '2.5000');
        $pack = $this->shopwiredLine(self::ORDER, 'PACK-P');
        $this->despatch('COMP-A', '4.0000');
        $this->despatch('COMP-B', '3.0000');

        $this->assertSame(['9.0000', self::PART_SUPPLIER], $this->lineCost($pack));
    }

    #[Test]
    public function a_pack_with_every_component_covered_ignores_their_supplier_costs(): void
    {
        $this->supplierCost('COMP-A', '50.0000');
        $this->supplierCost('COMP-B', '50.0000');
        $pack = $this->shopwiredLine(self::ORDER, 'PACK-P');
        $this->despatch('COMP-A', '4.0000');
        $this->despatch('COMP-B', '3.0000', 2);

        $this->assertSame(['10.0000', 'linnworks_despatch'], $this->lineCost($pack));
    }

    #[Test]
    public function a_pack_with_no_component_lines_keeps_its_own_supplier_cost(): void
    {
        $this->supplierCost('PACK-P', '20.0000');
        $this->supplierCost('COMP-A', '4.0000');
        $this->supplierCost('COMP-B', '3.0000');
        $pack = $this->shopwiredLine(self::ORDER, 'PACK-P');

        $this->assertSame(['20.0000', 'default_supplier'], $this->lineCost($pack));
    }

    #[Test]
    public function the_ranged_function_gives_the_views_pack_cost(): void
    {
        $pack = $this->shopwiredLine(self::ORDER, 'PACK-Q');
        $this->despatch('COMP-A', '4.0000');

        $ranged = DB::selectOne(
            'SELECT round(despatch_unit_cost, 4)::text AS cost FROM catalog.shopwired_linnworks_order_lines_between(?, ?)
             WHERE shopwired_order_line_id = ?',
            [self::PLACED_AT, '2026-10-15 10:00:01+00', $pack],
        );

        $this->assertSame('4.0000', $this->cost($pack));
        $this->assertSame('4.0000', $ranged?->cost);
    }

    private function cost(string $lineId): ?string
    {
        $row = DB::selectOne(
            'SELECT round(despatch_unit_cost, 4)::text AS cost FROM catalog.shopwired_linnworks_order_lines WHERE shopwired_order_line_id = ?',
            [$lineId],
        );
        $this->assertNotNull($row);

        /** @var object{cost: string|null} $row */
        return $row->cost;
    }

    /** @return array{string|null, string|null} unit_cost (4dp), cost_source */
    private function lineCost(string $lineId): array
    {
        $row = DB::selectOne(
            'SELECT round(unit_cost, 4)::text AS cost, cost_source FROM catalog.order_line_costs WHERE shopwired_order_line_id = ?',
            [$lineId],
        );
        $this->assertNotNull($row);

        /** @var object{cost: string|null, cost_source: string|null} $row */
        return [$row->cost, $row->cost_source];
    }

    /** @return string the Linnworks line's row id */
    private function despatch(string $sku, string $cost, int $quantity = 1, ?string $parentRowId = null, ?string $order = null): string
    {
        return $this->linnworksItem($order ?? $this->linnworks, $sku, $cost, $quantity, $this->stock[$sku], $parentRowId);
    }

    private function supplierCost(string $sku, string $purchasePrice): void
    {
        DB::table('linnworks.stock_item_suppliers')->insert([
            'id' => (string) Str::uuid(),
            'stock_item_id' => $this->stock[$sku],
            'supplier_id' => (string) Str::uuid(),
            'supplier_name' => 'Supplier',
            'purchase_price' => $purchasePrice,
            'is_default' => true,
            'supplier_currency' => 'GBP',
            'created_at' => self::PLACED_AT,
            'updated_at' => self::PLACED_AT,
        ]);
    }

    private function definition(string $pack, string $component, int $quantity): void
    {
        DB::table('linnworks.composite_definitions')->insert([
            'id' => (string) Str::uuid(),
            'pack_stock_item_id' => $this->stock[$pack],
            'component_stock_item_id' => $this->stock[$component],
            'quantity' => $quantity,
            'created_at' => self::PLACED_AT,
            'updated_at' => self::PLACED_AT,
        ]);
    }

    private function stockItem(string $itemNumber): string
    {
        $stockItemId = (string) Str::uuid();
        DB::table('linnworks.stock_items')->insert([
            'stock_item_id' => $stockItemId,
            'item_number' => $itemNumber,
            'item_title' => 'Stock ' . $itemNumber,
            'created_at' => self::PLACED_AT,
            'updated_at' => self::PLACED_AT,
        ]);

        return $stockItemId;
    }
}

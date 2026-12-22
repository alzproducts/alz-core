<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Catalog;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Concerns\SeedsProductProfitOrders;
use Tests\Feature\Concerns\SeedsRelatedLinnworksOrders;
use Tests\Feature\Concerns\SeedsShopwiredProductSkus;
use Tests\TestCase;

/** Costs of ShopWired lines whose SKU is not the item number of their Linnworks stock item. */
#[CoversNothing]
final class SkuStockItemCostTest extends TestCase
{
    use DatabaseTransactions;
    use SeedsProductProfitOrders;
    use SeedsRelatedLinnworksOrders;
    use SeedsShopwiredProductSkus;

    private const string DEFAULT_SUPPLIER = 'default_supplier';

    private const string DESPATCH = 'linnworks_despatch';

    private int $nextShopwiredExternalId = 2_146_000_000;

    private int $nextNumOrderId = 980_000_000;

    #[Test]
    public function renamed_sku_gets_the_default_supplier_cost_of_its_live_sku(): void
    {
        $this->rename('SSI-OLD', 'SSI-NEW');
        $this->supplierCost('SSI-NEW', '7.0000');

        $this->assertSame(['7.0000', self::DEFAULT_SUPPLIER], $this->soldAs('SSI-OLD'));
    }

    #[Test]
    public function channel_sku_gets_the_linked_stock_items_supplier_cost(): void
    {
        $this->channelLink('SSI-CAL', $this->supplierCost('SSI-ITEM', '7.0000'));

        $this->assertSame(['7.0000', self::DEFAULT_SUPPLIER], $this->soldAs('SSI-CAL'));
    }

    #[Test]
    public function renamed_sku_gets_the_supplier_cost_of_the_item_its_live_sku_is_linked_to(): void
    {
        $this->rename('SSI-OLD', 'SSI-NEW');
        $this->channelLink('SSI-NEW', $this->supplierCost('SSI-ITEM', '7.0000'));

        $this->assertSame(['7.0000', self::DEFAULT_SUPPLIER], $this->soldAs('SSI-OLD'));
    }

    #[Test]
    public function exact_sku_match_keeps_its_cost(): void
    {
        $this->rename('SSI-EXACT', 'SSI-NEW');
        $this->supplierCost('SSI-EXACT', '5.0000');
        $this->supplierCost('SSI-NEW', '7.0000');
        $linked = $this->supplierCost('SSI-ITEM', '9.0000');
        $this->channelLink('SSI-EXACT', $linked);
        $this->assertSame(['5.0000', self::DEFAULT_SUPPLIER], $this->soldAs('SSI-EXACT'));

        [$externalId, $lines] = $this->order([['sku' => 'SSI-EXACT']]);
        $order = $this->linnworksOrder((string) $externalId, 'LW' . $externalId);
        $this->linnworksItem($order, 'SSI-EXACT', '4.0000');
        $this->linnworksItem($order, 'SSI-ITEM', '8.0000', stockItemId: $linked);

        $this->assertSame(['4.0000', self::DESPATCH], $this->cost($lines['SSI-EXACT']));
    }

    #[Test]
    public function a_channel_sku_linked_to_several_items_has_no_cost(): void
    {
        $this->channelLink('SSI-CAL', $this->supplierCost('SSI-ITEM-1', '7.0000'));
        $this->channelLink('SSI-CAL', $this->supplierCost('SSI-ITEM-2', '8.0000'));

        $this->assertSame([null, null], $this->soldAs('SSI-CAL'));
    }

    #[Test]
    public function a_channel_sku_linked_to_an_archived_and_a_current_item_gets_the_current_items_cost(): void
    {
        $archived = $this->supplierCost('SSI-ITEM-1', '7.0000');
        DB::table('linnworks.stock_items')->where('stock_item_id', $archived)->update(['is_archived' => true]);
        $this->channelLink('SSI-CAL', $archived);
        $this->assertSame(['7.0000', self::DEFAULT_SUPPLIER], $this->soldAs('SSI-CAL'));

        $this->channelLink('SSI-CAL', $this->supplierCost('SSI-ITEM-2', '8.0000'));
        $this->assertSame(['8.0000', self::DEFAULT_SUPPLIER], $this->soldAs('SSI-CAL'));
    }

    #[Test]
    public function a_link_on_another_channel_gives_no_cost(): void
    {
        $item = $this->supplierCost('SSI-ITEM', '7.0000');
        $this->channelLink('SSI-CAL', $item, 'EBAY');
        $this->channelLink('SSI-CAL', $item, 'DATAIMPORTEXPORT', 'Trade');
        $this->assertSame([null, null], $this->soldAs('SSI-CAL'));

        $this->channelLink('SSI-CAL', $item);
        $this->assertSame(['7.0000', self::DEFAULT_SUPPLIER], $this->soldAs('SSI-CAL'));
    }

    #[Test]
    public function channel_sku_line_gets_the_linked_lines_despatch_cost(): void
    {
        $item = $this->supplierCost('SSI-ITEM', '7.0000');
        $this->channelLink('SSI-CAL', $item);
        [$externalId, $lines] = $this->order([['sku' => 'SSI-CAL']]);
        $order = $this->linnworksOrder((string) $externalId, 'LW' . $externalId);
        $this->linnworksItem($order, 'SSI-ITEM', '4.0000', stockItemId: $item);
        $this->linnworksItem($order, 'SSI-OTHER', '90.0000');

        $this->assertSame(['4.0000', self::DESPATCH], $this->cost($lines['SSI-CAL']));
    }

    #[Test]
    public function renamed_sku_line_gets_its_live_skus_despatch_cost(): void
    {
        $this->rename('SSI-OLD', 'SSI-NEW');
        $item = $this->supplierCost('SSI-NEW', '7.0000');
        [$externalId, $lines] = $this->order([['sku' => 'SSI-OLD']]);
        $order = $this->linnworksOrder((string) $externalId, 'LW' . $externalId);
        $this->linnworksItem($order, 'SSI-NEW', '4.0000', stockItemId: $item);

        $this->assertSame(['4.0000', self::DESPATCH], $this->cost($lines['SSI-OLD']));
    }

    #[Test]
    public function a_pack_sold_under_a_channel_sku_costs_from_its_despatched_components(): void
    {
        $pack = $this->supplierCost('SSI-PACK', '20.0000');
        $component = $this->supplierCost('SSI-COMP', '9.0000');
        DB::table('linnworks.composite_definitions')->insert([
            'id' => (string) Str::uuid(), 'pack_stock_item_id' => $pack, 'component_stock_item_id' => $component, 'quantity' => 2,
        ]);
        $this->channelLink('SSI-CAL', $pack);
        [$externalId, $lines] = $this->order([['sku' => 'SSI-CAL']]);
        $order = $this->linnworksOrder((string) $externalId, 'LW' . $externalId);
        $this->linnworksItem($order, 'SSI-COMP', '3.0000', 2, $component);

        $this->assertSame(['6.0000', self::DESPATCH], $this->cost($lines['SSI-CAL']));
    }

    #[Test]
    public function renamed_sku_sales_show_under_the_live_sku(): void
    {
        $this->rename('SSI-OLD', 'SSI-NEW');
        $this->supplierCost('SSI-NEW', '7.0000');
        $this->order([['sku' => 'SSI-OLD', 'quantity' => 2]]);
        $this->order([['sku' => 'SSI-NEW']]);

        $rows = DB::select(
            "SELECT sku, orders, units, cost, lines_without_cost FROM catalog.product_profit_report(
                '2026-11-01', '2026-11-02', '2026-11-01', '2026-11-01', NULL, false, ARRAY['SSI-OLD', 'SSI-NEW'], NULL, NULL, 'sku', 'asc', 500, 0
            )",
        );

        $this->assertSame(
            [['sku' => 'SSI-NEW', 'orders' => 2, 'units' => 3, 'cost' => '21.00', 'lines_without_cost' => 0]],
            \array_map(static fn(object $row): array => (array) $row, $rows),
        );
    }

    private function rename(string $oldSku, string $newSku): void
    {
        $this->product($newSku, 'Renamed product');
        $this->skuChange($oldSku, $newSku);
    }

    private function channelLink(string $channelSku, string $stockItemId, string $source = 'DATAIMPORTEXPORT', string $subSource = 'ShopWired'): void
    {
        DB::table('linnworks.channel_sku_links')->insert([
            'id' => (string) Str::uuid(),
            'stock_item_id' => $stockItemId,
            'source' => $source,
            'sub_source' => $subSource,
            'channel_sku' => $channelSku,
        ]);
    }

    /** @return array{string|null, string|null} unit_cost (4dp) and cost_source of a new sale of the SKU */
    private function soldAs(string $sku): array
    {
        [, $lines] = $this->order([['sku' => $sku]]);

        return $this->cost($lines[$sku]);
    }

    /** @return array{string|null, string|null} unit_cost (4dp), cost_source */
    private function cost(string $lineId): array
    {
        $row = DB::selectOne(
            'SELECT round(unit_cost, 4)::text AS cost, cost_source FROM catalog.order_line_costs WHERE shopwired_order_line_id = ?',
            [$lineId],
        );
        $this->assertNotNull($row);

        /** @var object{cost: string|null, cost_source: string|null} $row */
        return [$row->cost, $row->cost_source];
    }
}

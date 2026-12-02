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
final class ShopwiredLinnworksOrderLinesViewTest extends TestCase
{
    use DatabaseTransactions;

    private const string VIEW = 'catalog.shopwired_linnworks_order_lines';

    private const string SPLIT = 'SPLIT';

    private const string MERGE = 'ORDER MERGE';

    private const string RESEND = 'Order item resend';

    private const string EXCHANGE = 'Order item exchange';

    private int $nextShopwiredExternalId = 2_120_000_000;

    private int $nextNumOrderId = 910_000_000;

    #[Test]
    public function a_direct_order_line_of_the_same_sku_gives_its_stock_item_and_cost(): void
    {
        [$order, $lines] = $this->shopwiredOrder(['A']);
        $linnworks = $this->linnworksOrder((string) $order);
        $stockItem = $this->linnworksLine($linnworks, sku: 'A', quantity: 1, cost: '7.5000');

        $this->assertSame(['7.5000', $stockItem], $this->row($lines['A']));
    }

    #[Test]
    public function a_sku_split_across_direct_and_split_orders_takes_the_quantity_weighted_cost(): void
    {
        [$order, $lines] = $this->shopwiredOrder(['A']);
        $original = $this->linnworksOrder((string) $order);
        $piece = $this->linnworksOrder((string) $order);
        $this->relation(self::SPLIT, $original, $piece);
        $this->linnworksLine($original, sku: 'A', quantity: 1, cost: '10.0000');
        $this->linnworksLine($piece, sku: 'A', quantity: 2, cost: '13.0000');

        $this->assertSame('12.0000', $this->row($lines['A'])[0]);
    }

    #[Test]
    public function each_shopwired_line_of_a_merged_order_takes_the_merged_cost_of_its_own_sku(): void
    {
        [$firstOrder, $firstLines] = $this->shopwiredOrder(['A']);
        [$secondOrder, $secondLines] = $this->shopwiredOrder(['B']);
        $first = $this->linnworksOrder((string) $firstOrder);
        $second = $this->linnworksOrder((string) $secondOrder);
        $merged = $this->linnworksOrder(null, 'MERGED');
        $this->relation(self::MERGE, $merged, $first);
        $this->relation(self::MERGE, $merged, $second);
        $this->linnworksLine($first, sku: 'A', quantity: 1, cost: '99.0000');
        $this->linnworksLine($second, sku: 'B', quantity: 1, cost: '99.0000');
        $stockA = $this->linnworksLine($merged, sku: 'A', quantity: 1, cost: '4.0000');
        $stockB = $this->linnworksLine($merged, sku: 'B', quantity: 1, cost: '6.0000');

        $this->assertSame(['4.0000', $stockA], $this->row($firstLines['A']));
        $this->assertSame(['6.0000', $stockB], $this->row($secondLines['B']));
    }

    #[Test]
    public function a_line_with_no_linnworks_order_has_one_unmatched_row(): void
    {
        [, $lines] = $this->shopwiredOrder(['A']);

        $this->assertSame(1, $this->rowCount($lines['A']));
        $this->assertSame([null, null], $this->row($lines['A']));
    }

    #[Test]
    public function two_linnworks_lines_of_the_same_sku_give_one_row(): void
    {
        [$order, $lines] = $this->shopwiredOrder(['A']);
        $linnworks = $this->linnworksOrder((string) $order);
        $this->linnworksLine($linnworks, sku: 'A', quantity: 1, cost: '5.0000');
        $this->linnworksLine($linnworks, sku: 'A', quantity: 1, cost: '5.0000');

        $this->assertSame(1, $this->rowCount($lines['A']));
    }

    #[Test]
    public function a_line_whose_sku_the_linked_order_lacks_stays_unmatched(): void
    {
        [$order, $lines] = $this->shopwiredOrder(['A', 'B']);
        $linnworks = $this->linnworksOrder((string) $order);
        $this->linnworksLine($linnworks, sku: 'A', quantity: 1, cost: '5.0000');
        $this->linnworksLine($linnworks, sku: 'C', quantity: 1, cost: '6.0000');

        $this->assertSame([null, null], $this->row($lines['B']));
    }

    #[Test]
    public function the_agent_read_role_can_select_every_view_column(): void
    {
        $columns = $this->viewColumns();
        $unreadable = \array_values(\array_filter(
            $columns,
            static function (string $column): bool {
                $row = DB::selectOne(
                    "SELECT has_column_privilege('agent_readonly', ?, ?, 'SELECT') AS readable",
                    [self::VIEW, $column],
                );

                return !(bool) ($row->readable ?? false);
            },
        ));

        $this->assertNotSame([], $columns);
        $this->assertSame([], $unreadable);
    }

    #[Test]
    public function a_blank_sku_linnworks_line_matches_by_its_own_stock_items_item_number(): void
    {
        [$order, $lines] = $this->shopwiredOrder(['A']);
        $linnworks = $this->linnworksOrder((string) $order);
        $stockItem = $this->stockItem('A');
        $this->linnworksLine($linnworks, sku: '', quantity: 1, cost: '8.0000', itemNumber: 'OLD-A', stockItemId: $stockItem);

        $this->assertSame(['8.0000', $stockItem], $this->row($lines['A']));
    }

    #[Test]
    public function a_stock_item_stored_in_upper_case_still_matches(): void
    {
        [$order, $lines] = $this->shopwiredOrder(['A']);
        $linnworks = $this->linnworksOrder((string) $order);
        $stockItem = $this->stockItem('A', upperCase: true);
        $this->linnworksLine($linnworks, sku: '', quantity: 1, cost: '8.0000', itemNumber: 'OLD-A', stockItemId: $stockItem);

        $this->assertSame(['8.0000', $stockItem], $this->row($lines['A']));
    }

    #[Test]
    public function a_stock_item_stored_in_both_cases_counts_its_line_once(): void
    {
        [$order, $lines] = $this->shopwiredOrder(['A']);
        $linnworks = $this->linnworksOrder((string) $order);
        $stockItem = $this->stockItem('A', upperCase: true);
        $this->stockItem('A', stockItemId: $stockItem);
        $this->linnworksLine($linnworks, sku: '', quantity: 1, cost: '8.0000', itemNumber: 'OLD-A', stockItemId: $stockItem);
        $this->linnworksLine($linnworks, sku: 'A', quantity: 1, cost: '10.0000');

        $this->assertSame('9.0000', $this->row($lines['A'])[0]);
    }

    #[Test]
    public function an_uncosted_matched_line_leaves_the_costed_lines_average(): void
    {
        [$order, $lines] = $this->shopwiredOrder(['A']);
        $linnworks = $this->linnworksOrder((string) $order);
        $this->linnworksLine($linnworks, sku: 'A', quantity: 1, cost: '10.0000');
        $this->linnworksLine($linnworks, sku: 'A', quantity: 2, cost: '0.0000');

        $this->assertSame('10.0000', $this->row($lines['A'])[0]);
    }

    #[Test]
    public function a_line_matching_only_an_uncosted_line_has_null_cost_but_keeps_its_stock_item(): void
    {
        [$order, $lines] = $this->shopwiredOrder(['A']);
        $linnworks = $this->linnworksOrder((string) $order);
        $stockItem = $this->linnworksLine($linnworks, sku: 'A', quantity: 1, cost: '0.0000');

        $this->assertSame([null, $stockItem], $this->row($lines['A']));
    }

    #[Test]
    public function a_merge_source_order_lends_no_line_although_it_is_not_flagged_cancelled(): void
    {
        [$order, $lines] = $this->shopwiredOrder(['D']);
        $original = $this->linnworksOrder((string) $order);
        $merged = $this->linnworksOrder(null, 'MERGED');
        $this->relation(self::MERGE, $merged, $original);
        $this->linnworksLine($original, sku: 'D', quantity: 1, cost: '9.0000');
        $this->linnworksLine($merged, sku: 'E', quantity: 1, cost: '3.0000');

        $this->assertFalse((bool) DB::table('linnworks.orders')->where('linnworks_order_id', $original)->value('is_cancelled'));
        $this->assertSame([null, null], $this->row($lines['D']));
    }

    #[Test]
    public function a_linnworks_line_matches_on_its_channel_sku(): void
    {
        [$order, $lines] = $this->shopwiredOrder(['A']);
        $linnworks = $this->linnworksOrder((string) $order);
        $stockItem = $this->linnworksLine($linnworks, sku: 'X', quantity: 1, cost: '6.0000', channelSku: 'A', itemNumber: 'Y');

        $this->assertSame(['6.0000', $stockItem], $this->row($lines['A']));
    }

    #[Test]
    public function resend_and_exchange_orders_lend_no_line(): void
    {
        [$order, $lines] = $this->shopwiredOrder(['A']);
        $original = $this->linnworksOrder((string) $order);
        $resend = $this->linnworksOrder(null, 'RESEND-1');
        $exchange = $this->linnworksOrder(null, 'EXCHANGE-1');
        $this->relation(self::RESEND, $original, $resend);
        $this->relation(self::EXCHANGE, $original, $exchange);
        $this->linnworksLine($original, sku: 'Z', quantity: 1, cost: '2.0000');
        $this->linnworksLine($resend, sku: 'A', quantity: 1, cost: '5.0000');
        $this->linnworksLine($exchange, sku: 'A', quantity: 1, cost: '5.0000');

        $this->assertSame([null, null], $this->row($lines['A']));
    }

    #[Test]
    public function the_view_exposes_only_its_three_columns_and_no_reference_column(): void
    {
        $exposed = DB::table('information_schema.columns')
            ->where('table_schema', 'catalog')
            ->where('table_name', 'shopwired_linnworks_order_lines')
            ->whereIn('column_name', ['reference', 'reference_num', 'secondary_reference'])
            ->pluck('column_name')
            ->all();

        $this->assertSame(['shopwired_order_line_id', 'despatch_unit_cost', 'stock_item_id'], $this->viewColumns());
        $this->assertSame([], $exposed);
    }

    #[Test]
    public function blank_sku_lines_on_two_stock_items_sharing_the_item_number_give_one_row_and_no_stock_item(): void
    {
        [$order, $lines] = $this->shopwiredOrder(['A']);
        $linnworks = $this->linnworksOrder((string) $order);
        $this->linnworksLine($linnworks, sku: '', quantity: 1, cost: '4.0000', itemNumber: 'OLD-1', stockItemId: $this->stockItem('A'));
        $this->linnworksLine($linnworks, sku: '', quantity: 1, cost: '4.0000', itemNumber: 'OLD-2', stockItemId: $this->stockItem('A'));

        $this->assertSame(1, $this->rowCount($lines['A']));
        $this->assertSame(['4.0000', null], $this->row($lines['A']));
    }

    #[Test]
    public function a_linnworks_line_matches_on_its_item_number(): void
    {
        [$order, $lines] = $this->shopwiredOrder(['A']);
        $linnworks = $this->linnworksOrder((string) $order);
        $stockItem = $this->linnworksLine($linnworks, sku: 'X', quantity: 1, cost: '6.5000', channelSku: 'Y', itemNumber: 'A');

        $this->assertSame(['6.5000', $stockItem], $this->row($lines['A']));
    }

    #[Test]
    public function a_line_meeting_several_match_rules_counts_once(): void
    {
        [$order, $lines] = $this->shopwiredOrder(['A']);
        $linnworks = $this->linnworksOrder((string) $order);
        $this->linnworksLine($linnworks, sku: 'A', quantity: 1, cost: '10.0000', channelSku: 'A', itemNumber: 'A', stockItemId: $this->stockItem('A'));
        $this->linnworksLine($linnworks, sku: '', quantity: 1, cost: '13.0000', itemNumber: 'OLD-A', stockItemId: $this->stockItem('A'));

        $this->assertSame('11.5000', $this->row($lines['A'])[0]);
    }

    #[Test]
    public function two_matched_stock_items_give_the_weighted_cost_and_no_stock_item(): void
    {
        [$order, $lines] = $this->shopwiredOrder(['A']);
        $linnworks = $this->linnworksOrder((string) $order);
        $this->linnworksLine($linnworks, sku: 'A', quantity: 1, cost: '10.0000');
        $this->linnworksLine($linnworks, sku: 'A', quantity: 2, cost: '13.0000');

        $this->assertSame(['12.0000', null], $this->row($lines['A']));
    }

    #[Test]
    public function stock_item_ids_differing_only_in_capitals_give_that_stock_item_in_lower_case(): void
    {
        [$order, $lines] = $this->shopwiredOrder(['A']);
        $linnworks = $this->linnworksOrder((string) $order);
        $stockItem = $this->linnworksLine($linnworks, sku: 'A', quantity: 1, cost: '10.0000');
        $this->stockItem('A', upperCase: true, stockItemId: $stockItem);
        $this->linnworksLine($linnworks, sku: '', quantity: 1, cost: '10.0000', itemNumber: 'OLD-A', stockItemId: $stockItem);

        $this->assertSame(\mb_strtolower($stockItem), $this->row($lines['A'])[1]);
    }

    #[Test]
    public function a_zero_quantity_matched_line_leaves_the_average(): void
    {
        [$order, $lines] = $this->shopwiredOrder(['A']);
        $linnworks = $this->linnworksOrder((string) $order);
        $this->linnworksLine($linnworks, sku: 'A', quantity: 1, cost: '10.0000');
        $this->linnworksLine($linnworks, sku: 'A', quantity: 0, cost: '5.0000');

        $this->assertSame('10.0000', $this->row($lines['A'])[0]);
    }

    #[Test]
    public function a_blank_shopwired_sku_matches_no_blank_sku_linnworks_line(): void
    {
        [$order, $lines] = $this->shopwiredOrder(['']);
        $linnworks = $this->linnworksOrder((string) $order);
        $this->linnworksLine($linnworks, sku: '', quantity: 1, cost: '5.0000');

        $this->assertSame([null, null], $this->row($lines['']));
    }

    #[Test]
    public function only_lines_of_the_surviving_shopwired_order_get_rows(): void
    {
        $reference = 5_300_001;
        [, $supersededLines] = $this->shopwiredOrder(['A'], $reference, 'cancelled');
        [, $survivingLines] = $this->shopwiredOrder(['A'], $reference);

        $this->assertSame(0, $this->rowCount($supersededLines['A']));
        $this->assertSame(1, $this->rowCount($survivingLines['A']));
    }

    /** @return array{string|null, string|null} despatch_unit_cost (4dp), stock_item_id */
    private function row(string $lineId): array
    {
        $row = DB::selectOne(
            'SELECT round(despatch_unit_cost, 4)::text AS cost, stock_item_id::text AS stock_item_id FROM '
            . self::VIEW . ' WHERE shopwired_order_line_id = ?',
            [$lineId],
        );
        $this->assertNotNull($row);

        /** @var object{cost: string|null, stock_item_id: string|null} $row */
        return [$row->cost, $row->stock_item_id];
    }

    private function rowCount(string $lineId): int
    {
        return DB::table(self::VIEW)->where('shopwired_order_line_id', $lineId)->count();
    }

    /** @return list<string> */
    private function viewColumns(): array
    {
        /** @var list<string> */
        return DB::table('information_schema.columns')
            ->where('table_schema', 'catalog')
            ->where('table_name', 'shopwired_linnworks_order_lines')
            ->orderBy('ordinal_position')
            ->pluck('column_name')
            ->all();
    }

    /**
     * @param list<string> $skus
     *
     * @return array{int, array<string, string>} the order's external id, and line id by SKU
     */
    private function shopwiredOrder(array $skus, ?int $reference = null, string $lifecycleStatus = 'processing'): array
    {
        $externalId = $this->nextShopwiredExternalId++;
        $orderId = (string) Str::uuid();

        DB::table('shopwired.orders')->insert([
            'id' => $orderId,
            'external_id' => $externalId,
            'reference' => $reference ?? $externalId - 2_110_000_000,
            'total' => '10.000000',
            'sub_total_net' => '10.000000',
            'shipping_total_net' => '0.000000',
            'status_name' => 'Processing',
            'status_type' => 'processing',
            'lifecycle_status' => $lifecycleStatus,
            'customer_id' => 1,
            'customer_type' => 1,
            'billing_name' => 'Test Buyer',
            'billing_email' => 'buyer@example.test',
            'billing_address_line1' => '1 Test Street',
            'billing_city' => 'Testville',
            'billing_postcode' => 'TE1 1ST',
            'billing_country' => 'United Kingdom',
            'delivery_name' => 'Test Buyer',
            'delivery_email' => 'buyer@example.test',
            'delivery_address_line1' => '1 Test Street',
            'delivery_city' => 'Testville',
            'delivery_postcode' => 'TE1 1ST',
            'delivery_country' => 'United Kingdom',
            'shipping_charge_net' => '0.000000',
            'payment_method' => 'card',
            'order_placed_at' => '2026-11-01 10:00:00+00',
            'created_at' => '2026-11-01 10:00:00+00',
            'updated_at' => '2026-11-01 10:00:00+00',
        ]);

        $lines = [];
        foreach ($skus as $index => $sku) {
            $lineId = (string) Str::uuid();
            DB::table('shopwired.order_products')->insert([
                'id' => $lineId,
                'order_id' => $orderId,
                'order_external_id' => $externalId,
                'external_id' => $index + 1,
                'title' => 'Line ' . $sku,
                'sku' => $sku,
                'price' => '10.000000', 'price_vat' => '2.000000', 'total' => '10.000000', 'total_vat' => '2.000000',
                'original_price' => '10.000000',
                'quantity' => 1,
                'vat_rate' => '20.0',
                'created_at' => '2026-11-01 10:00:00+00',
                'updated_at' => '2026-11-01 10:00:00+00',
            ]);
            $lines[$sku] = $lineId;
        }

        return [$externalId, $lines];
    }

    /** A Linnworks order naming the ShopWired external id is the sale's direct order. */
    private function linnworksOrder(?string $secondaryReference, string $referenceNum = 'LW'): string
    {
        $linnworksOrderId = (string) Str::uuid();

        DB::table('linnworks.orders')->insert([
            'id' => (string) Str::uuid(),
            'linnworks_order_id' => $linnworksOrderId,
            'num_order_id' => $this->nextNumOrderId++,
            'processed' => false,
            'last_updated' => '2026-11-01 10:00:00+00',
            'reference_num' => $referenceNum,
            'external_reference_num' => '',
            'secondary_reference' => $secondaryReference,
            'status' => 1,
            'is_cancelled' => false,
            'source' => 'SHOPWIRED',
            'sub_source' => '',
            'fulfilment_location_id' => (string) Str::uuid(),
            'folder_names' => '[]',
            'total_charge' => '10.00',
            'subtotal' => '10.00',
            'tax' => '0.00',
            'payment_method' => 'card',
            'payment_method_id' => (string) Str::uuid(),
            'currency' => 'GBP',
            'postal_service_name' => '',
            'vendor' => '',
            'postage_cost' => '0.00',
            'postage_cost_ex_tax' => '0.00',
            'tracking_number' => '',
            'channel_buyer_name' => '',
            'ship_email' => '',
            'ship_full_name' => '',
            'ship_company' => '',
            'ship_address1' => '',
            'ship_address2' => '',
            'ship_address3' => '',
            'ship_town' => '',
            'ship_postcode' => '',
            'ship_country' => '',
            'bill_full_name' => '',
            'bill_company' => '',
            'bill_address1' => '',
            'bill_address2' => '',
            'bill_address3' => '',
            'bill_town' => '',
            'bill_postcode' => '',
            'bill_country' => '',
            'created_at' => '2026-11-01 10:00:00+00',
            'updated_at' => '2026-11-01 10:00:00+00',
        ]);

        return $linnworksOrderId;
    }

    /** @return string the line's stock item id */
    private function linnworksLine(
        string $order,
        string $sku,
        int $quantity,
        string $cost,
        string $channelSku = '',
        string $itemNumber = 'N',
        ?string $stockItemId = null,
    ): string {
        $stockItemId ??= (string) Str::uuid();

        DB::table('linnworks.order_items')->insert([
            'id' => (string) Str::uuid(),
            'linnworks_order_id' => $order,
            'row_id' => (string) Str::uuid(),
            'parent_item_id' => null,
            'stock_item_id' => $stockItemId,
            'item_number' => $itemNumber,
            'sku' => $sku,
            'item_source' => 'x',
            'title' => 't',
            'category_id' => (string) Str::uuid(),
            'quantity' => $quantity,
            'price_per_unit' => '1.0000',
            'unit_cost' => '0.0000',
            'despatch_stock_unit_cost' => $cost,
            'discount' => '0', 'tax_rate' => '0', 'cost' => '0', 'cost_inc_tax' => '0', 'sales_tax' => '0',
            'tax_cost_inclusive' => false,
            'discount_value' => '0', 'weight' => '0',
            'channel_sku' => $channelSku, 'channel_title' => '',
            'batch_number_scan_required' => false, 'serial_number_scan_required' => false,
            'is_service' => false, 'is_unlinked' => false,
            'added_date' => '2026-11-01 10:00:00+00',
            'created_at' => '2026-11-01 10:00:00+00', 'updated_at' => '2026-11-01 10:00:00+00',
        ]);

        return $stockItemId;
    }

    /** @return string the lowercase stock item id, as an order line's uuid column holds it */
    private function stockItem(string $itemNumber, bool $upperCase = false, ?string $stockItemId = null): string
    {
        $stockItemId ??= (string) Str::uuid();

        DB::table('linnworks.stock_items')->insert([
            'stock_item_id' => $upperCase ? \mb_strtoupper($stockItemId) : $stockItemId,
            'item_number' => $itemNumber,
            'item_title' => 'Stock ' . $itemNumber,
            'created_at' => '2026-11-01 10:00:00+00',
            'updated_at' => '2026-11-01 10:00:00+00',
        ]);

        return $stockItemId;
    }

    private function relation(string $linkType, string $parent, string $child): void
    {
        DB::table('linnworks.order_relations')->insert([
            'id' => (string) Str::uuid(),
            'linnworks_relation_id' => (string) Str::uuid(),
            'parent_linnworks_order_id' => $parent,
            'child_linnworks_order_id' => $child,
            'link_type' => $linkType,
            'created_at' => '2026-11-01 10:00:00+00',
            'updated_at' => '2026-11-01 10:00:00+00',
        ]);
    }
}

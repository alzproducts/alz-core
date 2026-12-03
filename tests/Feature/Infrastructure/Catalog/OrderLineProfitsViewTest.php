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
final class OrderLineProfitsViewTest extends TestCase
{
    use DatabaseTransactions;

    private const string VIEW = 'catalog.order_line_profits';

    private const string FREE_STANDARD = 'Free Standard (2-3 Working Days)';

    private int $nextShopwiredExternalId = 2_130_000_000;

    private int $nextNumOrderId = 920_000_000;

    #[Test]
    public function the_absorbed_delivery_estimate_splits_by_line_total(): void
    {
        $this->standardDeliveryCosts('3.50');
        [, $lines] = $this->order([
            ['sku' => 'A', 'total' => '30.000000'],
            ['sku' => 'B', 'total' => '10.000000'],
        ], ['shipping_total_net' => '0.000000', 'shipping_method' => self::FREE_STANDARD]);

        $this->assertSame('2.6250', $this->value($lines['A'], 'round(absorbed_delivery_estimate, 4)'));
        $this->assertSame('0.8750', $this->value($lines['B'], 'round(absorbed_delivery_estimate, 4)'));
    }

    #[Test]
    public function the_absorbed_delivery_estimate_splits_by_quantity_when_the_totals_are_zero(): void
    {
        $this->standardDeliveryCosts('3.50');
        [, $lines] = $this->order([
            ['sku' => 'A', 'total' => '0.000000', 'quantity' => 1],
            ['sku' => 'B', 'total' => '0.000000', 'quantity' => 3],
        ], ['shipping_total_net' => '0.000000', 'shipping_method' => self::FREE_STANDARD]);

        $this->assertSame('0.8750', $this->value($lines['A'], 'round(absorbed_delivery_estimate, 4)'));
        $this->assertSame('2.6250', $this->value($lines['B'], 'round(absorbed_delivery_estimate, 4)'));
    }

    #[Test]
    public function the_payment_type_is_the_orders(): void
    {
        [$order, $lines] = $this->order([['sku' => 'A']], ['payment_method_raw' => 'Admin Order']);

        $this->assertSame('ACCOUNT', DB::table('catalog.orders_view')->where('external_id', $order)->value('payment_type'));
        $this->assertSame('ACCOUNT', $this->value($lines['A'], 'payment_type'));
    }

    #[Test]
    public function a_linnworks_despatch_cost_outranks_the_default_supplier_cost(): void
    {
        [$order, $lines] = $this->order([['sku' => 'A']]);
        $stockItem = $this->despatched($order, 'A', '4.0000');
        $this->supplier($stockItem, '6.0000');

        $this->assertSame(['4.0000', 'linnworks_despatch'], $this->cost($lines['A']));
    }

    #[Test]
    public function an_unlinked_line_takes_the_default_supplier_cost_of_its_sku(): void
    {
        [, $lines] = $this->order([['sku' => 'A']]);
        $this->supplier($this->stockItem('A'), '6.0000');

        $this->assertSame(['6.0000', 'default_supplier'], $this->cost($lines['A']));
    }

    #[Test]
    public function a_line_with_no_cost_keeps_its_row_with_null_cost(): void
    {
        [, $lines] = $this->order([['sku' => 'A']]);

        $this->assertSame(1, $this->rowCount($lines['A']));
        $this->assertSame([null, null], $this->cost($lines['A']));
    }

    #[Test]
    public function a_cancelled_order_gives_no_rows(): void
    {
        [, $lines] = $this->order([['sku' => 'A']], ['lifecycle_status' => 'cancelled']);

        $this->assertSame(0, $this->rowCount($lines['A']));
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
    public function the_view_exposes_no_order_reference_or_customer_column(): void
    {
        $columns = $this->viewColumns();

        $this->assertNotSame([], $columns);
        $this->assertSame([], \array_values(\array_intersect(
            $columns,
            ['reference', 'billing_email', 'billing_name', 'customer_id'],
        )));
    }

    #[Test]
    public function the_linked_stock_items_supplier_cost_outranks_the_skus_stock_item(): void
    {
        [$order, $lines] = $this->order([['sku' => 'A']]);
        $linked = $this->despatched($order, 'A', '0.0000', itemNumber: 'OTHER');
        $this->supplier($linked, '5.0000');
        $this->supplier($this->stockItem('A'), '7.0000');

        $this->assertSame(['5.0000', 'default_supplier'], $this->cost($lines['A']));
    }

    #[Test]
    public function shopwireds_cost_price_is_never_a_cost(): void
    {
        [, $lines] = $this->order([['sku' => 'A', 'cost_price' => '8.000000']]);

        $this->assertSame([null, null], $this->cost($lines['A']));
    }

    #[Test]
    public function the_custom_product_is_never_costed(): void
    {
        [$order, $lines] = $this->order([['sku' => '1005684']]);
        $stockItem = $this->despatched($order, '1005684', '40.0000');
        $this->supplier($stockItem, '6.0000');

        $this->assertSame([null, 'custom_product'], $this->cost($lines['1005684']));
    }

    #[Test]
    public function a_refunded_despatched_order_gives_no_rows(): void
    {
        [$order, $lines] = $this->order([['sku' => 'A']], ['lifecycle_status' => 'refunded']);
        $this->despatched($order, 'A', '4.0000');

        $this->assertSame(0, $this->rowCount($lines['A']));
    }

    #[Test]
    public function a_part_refunded_order_keeps_its_rows(): void
    {
        [, $lines] = $this->order([['sku' => 'A'], ['sku' => 'B']], ['lifecycle_status' => 'part_refunded']);

        $this->assertSame(1, $this->rowCount($lines['A']));
        $this->assertSame(1, $this->rowCount($lines['B']));
    }

    #[Test]
    public function adhoc_shipping_charge_lines_give_no_rows(): void
    {
        [, $lines] = $this->order([['sku' => '100324'], ['sku' => '1005688'], ['sku' => 'A']]);

        $this->assertSame(0, $this->rowCount($lines['100324']));
        $this->assertSame(0, $this->rowCount($lines['1005688']));
        $this->assertSame(1, $this->rowCount($lines['A']));
    }

    #[Test]
    public function an_unlinked_sku_carried_by_two_stock_items_is_not_costed(): void
    {
        [, $lines] = $this->order([['sku' => 'A']]);
        $this->supplier($this->stockItem('A'), '5.0000');
        $this->supplier($this->stockItem('A'), '7.0000');

        $this->assertSame([null, null], $this->cost($lines['A']));
    }

    #[Test]
    public function a_row_carries_the_lines_sales_and_the_orders_identity_and_placed_at(): void
    {
        [$order, $lines] = $this->order(
            [['sku' => 'A', 'quantity' => 2, 'total' => '30.000000']],
            ['order_placed_at' => '2026-11-01 23:30:00+00'],
        );

        $row = DB::selectOne(
            'SELECT sku, order_external_id, quantity, net_sales::text AS net_sales, '
            . "placed_at = '2026-11-01 23:30:00+00'::timestamptz AS placed_matches, "
            . 'placed_at = (SELECT placed_at FROM catalog.orders_view WHERE external_id = ?) AS placed_unchanged FROM '
            . self::VIEW . ' WHERE shopwired_order_line_id = ?',
            [$order, $lines['A']],
        );
        $this->assertNotNull($row);

        /** @var object{sku: string, order_external_id: int, quantity: int, net_sales: string, placed_matches: bool, placed_unchanged: bool} $row */
        $this->assertSame('A', $row->sku);
        $this->assertSame($order, $row->order_external_id);
        $this->assertSame(2, $row->quantity);
        $this->assertSame('30.000000', $row->net_sales);
        $this->assertTrue($row->placed_matches);
        $this->assertTrue($row->placed_unchanged);
    }

    #[Test]
    public function an_upper_case_supplier_row_still_costs_the_linked_stock_item(): void
    {
        [$order, $lines] = $this->order([['sku' => 'A']]);
        $stockItem = $this->despatched($order, 'A', '0.0000');
        $this->supplier(\mb_strtoupper($stockItem), '5.0000');

        $this->assertSame(['5.0000', 'default_supplier'], $this->cost($lines['A']));
    }

    #[Test]
    public function a_linked_stock_item_without_a_supplier_cost_takes_no_cost_by_sku(): void
    {
        [$order, $lines] = $this->order([['sku' => 'A']]);
        $this->despatched($order, 'A', '0.0000', itemNumber: 'OTHER');
        $this->supplier($this->stockItem('A'), '7.0000');

        $this->assertSame([null, null], $this->cost($lines['A']));
    }

    #[Test]
    public function the_newer_of_two_supplier_rows_differing_only_in_capitals_gives_the_cost(): void
    {
        [$order, $lines] = $this->order([['sku' => 'A']]);
        $stockItem = $this->despatched($order, 'A', '0.0000');
        $this->supplier(\mb_strtoupper($stockItem), '5.0000', 'S1', '2026-11-01 10:00:00+00');
        $this->supplier($stockItem, '6.0000', 'S1', '2026-11-02 10:00:00+00');

        $this->assertSame(['6.0000', 'default_supplier'], $this->cost($lines['A']));
    }

    /** @return array{string|null, string|null} unit_cost (4dp), cost_source */
    private function cost(string $lineId): array
    {
        $row = DB::selectOne(
            'SELECT round(unit_cost, 4)::text AS unit_cost, cost_source FROM ' . self::VIEW
            . ' WHERE shopwired_order_line_id = ?',
            [$lineId],
        );
        $this->assertNotNull($row);

        /** @var object{unit_cost: string|null, cost_source: string|null} $row */
        return [$row->unit_cost, $row->cost_source];
    }

    private function value(string $lineId, string $expression): mixed
    {
        $row = DB::selectOne(
            'SELECT (' . $expression . ')::text AS value FROM ' . self::VIEW . ' WHERE shopwired_order_line_id = ?',
            [$lineId],
        );
        $this->assertNotNull($row);

        /** @var object{value: mixed} $row */
        return $row->value;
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
            ->where('table_name', 'order_line_profits')
            ->orderBy('ordinal_position')
            ->pluck('column_name')
            ->all();
    }

    private function standardDeliveryCosts(string $cost): void
    {
        DB::table('catalog.free_delivery_shipping_costs')->where('delivery_type', 'Standard')->update(['cost' => $cost]);
    }

    /**
     * @param list<array{sku: string, total?: string, quantity?: int, cost_price?: string}> $lines
     * @param array<string, string|null> $overrides shopwired.orders columns
     *
     * @return array{int, array<string, string>} the order's external id, and line id by SKU
     */
    private function order(array $lines, array $overrides = []): array
    {
        $externalId = $this->nextShopwiredExternalId++;
        $orderId = (string) Str::uuid();

        DB::table('shopwired.orders')->insert(\array_merge([
            'id' => $orderId,
            'external_id' => $externalId,
            'reference' => $externalId - 2_120_000_000,
            'total' => '10.000000',
            'sub_total_net' => '10.000000',
            'shipping_total_net' => '5.000000',
            'status_name' => 'Processing',
            'status_type' => 'processing',
            'lifecycle_status' => 'processing',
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
        ], $overrides));

        $lineIds = [];
        foreach ($lines as $index => $line) {
            $lineId = (string) Str::uuid();
            $total = $line['total'] ?? '10.000000';
            DB::table('shopwired.order_products')->insert([
                'id' => $lineId,
                'order_id' => $orderId,
                'order_external_id' => $externalId,
                'external_id' => $index + 1,
                'title' => 'Line ' . $line['sku'],
                'sku' => $line['sku'],
                'price' => $total, 'price_vat' => '0.000000', 'total' => $total, 'total_vat' => '0.000000',
                'original_price' => $total,
                'cost_price' => $line['cost_price'] ?? null,
                'quantity' => $line['quantity'] ?? 1,
                'vat_rate' => '20.0',
                'created_at' => '2026-11-01 10:00:00+00',
                'updated_at' => '2026-11-01 10:00:00+00',
            ]);
            $lineIds[$line['sku']] = $lineId;
        }

        return [$externalId, $lineIds];
    }

    /**
     * A direct Linnworks order despatching one line of the SKU; a zero cost leaves the link view's cost null.
     *
     * @return string the despatched stock item id, lower-case as the link view holds it
     */
    private function despatched(int $shopwiredExternalId, string $sku, string $cost, string $itemNumber = 'N'): string
    {
        $linnworksOrderId = (string) Str::uuid();
        $stockItemId = (string) Str::uuid();

        DB::table('linnworks.orders')->insert([
            'id' => (string) Str::uuid(),
            'linnworks_order_id' => $linnworksOrderId,
            'num_order_id' => $this->nextNumOrderId++,
            'processed' => true,
            'last_updated' => '2026-11-01 10:00:00+00',
            'reference_num' => 'LW',
            'external_reference_num' => '',
            'secondary_reference' => (string) $shopwiredExternalId,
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

        DB::table('linnworks.order_items')->insert([
            'id' => (string) Str::uuid(),
            'linnworks_order_id' => $linnworksOrderId,
            'row_id' => (string) Str::uuid(),
            'parent_item_id' => null,
            'stock_item_id' => $stockItemId,
            'item_number' => $itemNumber,
            'sku' => $sku,
            'item_source' => 'x',
            'title' => 't',
            'category_id' => (string) Str::uuid(),
            'quantity' => 1,
            'price_per_unit' => '1.0000',
            'unit_cost' => '0.0000',
            'despatch_stock_unit_cost' => $cost,
            'discount' => '0', 'tax_rate' => '0', 'cost' => '0', 'cost_inc_tax' => '0', 'sales_tax' => '0',
            'tax_cost_inclusive' => false,
            'discount_value' => '0', 'weight' => '0',
            'channel_sku' => '', 'channel_title' => '',
            'batch_number_scan_required' => false, 'serial_number_scan_required' => false,
            'is_service' => false, 'is_unlinked' => false,
            'added_date' => '2026-11-01 10:00:00+00',
            'created_at' => '2026-11-01 10:00:00+00', 'updated_at' => '2026-11-01 10:00:00+00',
        ]);

        return $stockItemId;
    }

    /** @return string the stock item id */
    private function stockItem(string $itemNumber): string
    {
        $stockItemId = (string) Str::uuid();

        DB::table('linnworks.stock_items')->insert([
            'stock_item_id' => $stockItemId,
            'item_number' => $itemNumber,
            'item_title' => 'Stock ' . $itemNumber,
            'created_at' => '2026-11-01 10:00:00+00',
            'updated_at' => '2026-11-01 10:00:00+00',
        ]);

        return $stockItemId;
    }

    private function supplier(
        string $stockItemId,
        string $purchasePrice,
        ?string $supplierId = null,
        string $updatedAt = '2026-11-01 10:00:00+00',
    ): void {
        DB::table('linnworks.stock_item_suppliers')->insert([
            'id' => (string) Str::uuid(),
            'stock_item_id' => $stockItemId,
            'supplier_id' => $supplierId ?? (string) Str::uuid(),
            'supplier_name' => 'Supplier',
            'purchase_price' => $purchasePrice,
            'is_default' => true,
            'supplier_currency' => 'GBP',
            'created_at' => '2026-11-01 10:00:00+00',
            'updated_at' => $updatedAt,
        ]);
    }
}

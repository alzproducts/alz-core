<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Catalog;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Concerns\SeedsProductProfitOrders;
use Tests\TestCase;

#[CoversNothing]
final class ProductProfitLinesViewTest extends TestCase
{
    use DatabaseTransactions;
    use SeedsProductProfitOrders;

    private const string VIEW = 'catalog.product_profit_lines';

    private const string MIGRATION = 'database/migrations/2026_12_04_100000_create_catalog_product_profit_lines_view.php';

    private const string SALE_LINES_MIGRATION = 'database/migrations/2026_12_05_400000_create_catalog_product_profit_sale_lines_view.php';

    private int $nextShopwiredExternalId = 2_141_000_000;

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
    public function a_cancelled_order_gives_no_rows(): void
    {
        [, $lines] = $this->order([['sku' => 'A']], ['lifecycle_status' => 'cancelled']);

        $this->assertSame(0, $this->rowCount($lines['A']));
    }

    #[Test]
    public function a_refunded_despatched_order_gives_no_rows(): void
    {
        [$order, $lines] = $this->order([['sku' => 'A']], ['lifecycle_status' => 'refunded']);
        $this->despatched($order, 'A');

        $this->assertSame(1, DB::table('catalog.shopwired_linnworks_order_lines')
            ->where('shopwired_order_line_id', $lines['A'])->whereNotNull('stock_item_id')->count());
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
    public function a_row_carries_the_lines_sales_and_the_orders_identity_and_placed_at(): void
    {
        [$order, $lines] = $this->order(
            [['sku' => 'A', 'quantity' => 2, 'total' => '30.000000']],
            ['order_placed_at' => '2026-11-01 23:30:00+00'],
        );

        $row = DB::selectOne(
            'SELECT sku, order_external_id, quantity, net_sales::text AS net_sales, '
            . "placed_at = '2026-11-01 23:30:00+00'::timestamptz AS placed_matches FROM "
            . self::VIEW . ' WHERE shopwired_order_line_id = ?',
            [$lines['A']],
        );
        $this->assertNotNull($row);

        /** @var object{sku: string, order_external_id: int, quantity: int, net_sales: string, placed_matches: bool} $row */
        $this->assertSame('A', $row->sku);
        $this->assertSame($order, $row->order_external_id);
        $this->assertSame(2, $row->quantity);
        $this->assertSame('30.000000', $row->net_sales);
        $this->assertTrue($row->placed_matches);
    }

    #[Test]
    public function a_line_carries_its_cost_from_the_cost_view_and_keeps_its_row_without_one(): void
    {
        [, $lines] = $this->order([['sku' => 'PPL-COSTED'], ['sku' => 'PPL-UNCOSTED']]);
        $this->supplierCost('PPL-COSTED', '12.0000');

        $this->assertSame('12.0000|default_supplier', $this->value($lines['PPL-COSTED'], "round(unit_cost, 4) || '|' || cost_source"));
        $this->assertSame(1, $this->rowCount($lines['PPL-UNCOSTED']));
        $this->assertNull($this->value($lines['PPL-UNCOSTED'], 'unit_cost'));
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

        $this->assertCount(11, $columns);
        $this->assertSame([], $unreadable);
    }

    #[Test]
    public function the_supabase_client_roles_cannot_read_the_view(): void
    {
        foreach (['authenticated', 'anon'] as $role) {
            $row = DB::selectOne("SELECT has_table_privilege(?, ?, 'SELECT') AS readable", [$role, self::VIEW]);

            $this->assertFalse((bool) ($row->readable ?? true), $role);
        }
    }

    #[Test]
    public function the_migration_reads_the_cost_view_inside_a_materialized_cte(): void
    {
        $sql = (string) \file_get_contents(\base_path(self::MIGRATION));

        $this->assertMatchesRegularExpression(
            '/WITH\s+cost\s+AS\s+MATERIALIZED\s*\(\s*SELECT[^)]*FROM\s+catalog\.order_line_costs\s*\)/',
            $sql,
        );
    }

    #[Test]
    public function the_views_columns_are_unchanged_across_the_sale_lines_migration(): void
    {
        /** @var Migration $migration */
        $migration = require \base_path(self::SALE_LINES_MIGRATION);
        $migration->down();
        $before = $this->columnShape();
        $migration->up();

        $this->assertSame($before, $this->columnShape());
        $this->assertSame([
            ['shopwired_order_line_id', 'uuid', 1],
            ['order_external_id', 'integer', 2],
            ['placed_at', 'timestamp with time zone', 3],
            ['sku', 'character varying', 4],
            ['title', 'character varying', 5],
            ['quantity', 'integer', 6],
            ['net_sales', 'numeric', 7],
            ['unit_cost', 'numeric', 8],
            ['cost_source', 'text', 9],
            ['absorbed_delivery_estimate', 'numeric', 10],
            ['payment_type', 'text', 11],
        ], $before);
    }

    /** @return list<array{string, string, int}> */
    private function columnShape(): array
    {
        return \array_map(
            static fn(object $row): array => [$row->column_name, $row->data_type, (int) $row->ordinal_position],
            DB::select(
                "SELECT column_name, data_type, ordinal_position FROM information_schema.columns
                 WHERE table_schema = 'catalog' AND table_name = 'product_profit_lines' ORDER BY ordinal_position",
            ),
        );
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
            ->where('table_name', 'product_profit_lines')
            ->orderBy('ordinal_position')
            ->pluck('column_name')
            ->all();
    }

    /** A direct, processed Linnworks order despatching one line of the SKU. */
    private function despatched(int $shopwiredExternalId, string $sku): void
    {
        $linnworksOrderId = (string) Str::uuid();
        $blank = \array_fill_keys([
            'reference_num', 'external_reference_num', 'sub_source', 'postal_service_name', 'vendor', 'tracking_number',
            'channel_buyer_name', 'ship_email', 'ship_full_name', 'ship_company', 'ship_address1', 'ship_address2',
            'ship_address3', 'ship_town', 'ship_postcode', 'ship_country', 'bill_full_name', 'bill_company',
            'bill_address1', 'bill_address2', 'bill_address3', 'bill_town', 'bill_postcode', 'bill_country',
        ], '');

        DB::table('linnworks.orders')->insert($blank + [
            'id' => (string) Str::uuid(),
            'linnworks_order_id' => $linnworksOrderId,
            'num_order_id' => $shopwiredExternalId - 1_200_000_000,
            'processed' => true,
            'last_updated' => '2026-11-01 10:00:00+00',
            'secondary_reference' => (string) $shopwiredExternalId,
            'status' => 1,
            'is_cancelled' => false,
            'source' => 'SHOPWIRED',
            'fulfilment_location_id' => (string) Str::uuid(),
            'folder_names' => '[]',
            'total_charge' => '10.00',
            'subtotal' => '10.00',
            'tax' => '0.00',
            'payment_method' => 'card',
            'payment_method_id' => (string) Str::uuid(),
            'currency' => 'GBP',
            'postage_cost' => '0.00',
            'postage_cost_ex_tax' => '0.00',
            'created_at' => '2026-11-01 10:00:00+00',
            'updated_at' => '2026-11-01 10:00:00+00',
        ]);

        DB::table('linnworks.order_items')->insert([
            'id' => (string) Str::uuid(),
            'linnworks_order_id' => $linnworksOrderId,
            'row_id' => (string) Str::uuid(),
            'parent_item_id' => null,
            'stock_item_id' => (string) Str::uuid(),
            'item_number' => 'N',
            'sku' => $sku,
            'item_source' => 'x',
            'title' => 't',
            'category_id' => (string) Str::uuid(),
            'quantity' => 1,
            'price_per_unit' => '1.0000',
            'unit_cost' => '0.0000',
            'despatch_stock_unit_cost' => '4.0000',
            'discount' => '0', 'tax_rate' => '0', 'cost' => '0', 'cost_inc_tax' => '0', 'sales_tax' => '0',
            'tax_cost_inclusive' => false,
            'discount_value' => '0', 'weight' => '0',
            'channel_sku' => '', 'channel_title' => '',
            'batch_number_scan_required' => false, 'serial_number_scan_required' => false,
            'is_service' => false, 'is_unlinked' => false,
            'added_date' => '2026-11-01 10:00:00+00',
            'created_at' => '2026-11-01 10:00:00+00', 'updated_at' => '2026-11-01 10:00:00+00',
        ]);
    }
}

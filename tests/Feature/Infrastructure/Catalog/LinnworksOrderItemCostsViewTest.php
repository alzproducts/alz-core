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
final class LinnworksOrderItemCostsViewTest extends TestCase
{
    use DatabaseTransactions;

    private int $nextNumOrderId = 910_000_000;

    #[Test]
    public function a_line_without_children_takes_its_despatch_stock_unit_cost_not_unit_cost(): void
    {
        $order = $this->order();
        $line = $this->item($order, quantity: 1, despatchCost: '4.5000', unitCost: '0.0000');

        $this->assertSame([$line => '4.5000'], $this->costs($order));
    }

    #[Test]
    public function a_composite_sums_child_cost_times_quantity_over_its_own_quantity(): void
    {
        $order = $this->order();
        $parent = $this->item($order, quantity: 2, despatchCost: '0.0000');
        $this->item($order, quantity: 2, despatchCost: '3.0000', parent: $parent);
        $this->item($order, quantity: 4, despatchCost: '1.0000', parent: $parent);

        $this->assertEquals([$parent => '5'], \array_map(static fn(?string $c): ?string => $c === null ? null : (string) (float) $c, $this->costs($order)));
    }

    #[Test]
    public function a_composite_ignores_its_own_despatch_cost(): void
    {
        $order = $this->order();
        $parent = $this->item($order, quantity: 1, despatchCost: '9.0000');
        $this->item($order, quantity: 1, despatchCost: '3.0000', parent: $parent);
        $this->item($order, quantity: 1, despatchCost: '4.0000', parent: $parent);

        $this->assertEquals(7.0, (float) $this->costs($order)[$parent]);
    }

    #[Test]
    public function a_composite_with_a_zero_cost_child_is_null(): void
    {
        $order = $this->order();
        $parent = $this->item($order, quantity: 1, despatchCost: '0.0000');
        $this->item($order, quantity: 1, despatchCost: '3.0000', parent: $parent);
        $this->item($order, quantity: 1, despatchCost: '0.0000', parent: $parent);

        $this->assertSame([$parent => null], $this->costs($order));
    }

    #[Test]
    public function a_composite_whose_children_all_have_zero_quantity_is_null(): void
    {
        $order = $this->order();
        $parent = $this->item($order, quantity: 1, despatchCost: '0.0000');
        $this->item($order, quantity: 0, despatchCost: '3.0000', parent: $parent);
        $this->item($order, quantity: 0, despatchCost: '4.0000', parent: $parent);

        $this->assertSame([$parent => null], $this->costs($order));
    }

    #[Test]
    public function a_composite_of_quantity_two_averages_two_unit_children(): void
    {
        $order = $this->order();
        $parent = $this->item($order, quantity: 2, despatchCost: '0.0000');
        $this->item($order, quantity: 1, despatchCost: '3.0000', parent: $parent);
        $this->item($order, quantity: 1, despatchCost: '4.0000', parent: $parent);

        $this->assertEquals(3.5, (float) $this->costs($order)[$parent]);
    }

    #[Test]
    public function children_get_no_row_of_their_own(): void
    {
        $order = $this->order();
        $parent = $this->item($order, quantity: 1, despatchCost: '0.0000');
        $this->item($order, quantity: 1, despatchCost: '3.0000', parent: $parent);

        $this->assertSame([$parent], \array_keys($this->costs($order)));
    }

    #[Test]
    public function a_zero_cost_line_without_children_is_null(): void
    {
        $order = $this->order();
        $line = $this->item($order, quantity: 1, despatchCost: '0.0000');

        $this->assertSame([$line => null], $this->costs($order));
    }

    #[Test]
    public function a_service_line_has_no_row(): void
    {
        $order = $this->order();
        $this->item($order, quantity: 1, despatchCost: '2.0000', service: true);

        $this->assertSame([], $this->costs($order));
    }

    #[Test]
    public function the_agent_read_role_can_select_every_view_column(): void
    {
        $rows = DB::select(
            "SELECT column_name, has_column_privilege('agent_readonly', 'linnworks.order_item_costs', column_name, 'SELECT') AS readable
             FROM information_schema.columns
             WHERE table_schema = 'linnworks' AND table_name = 'order_item_costs'",
        );

        $this->assertNotSame([], $rows);
        $this->assertSame([], \array_values(\array_filter($rows, static fn(object $r): bool => !$r->readable)));
    }

    /** @return array<string, ?string> row_id => despatch_unit_cost */
    private function costs(string $order): array
    {
        $out = [];
        foreach (DB::select('SELECT row_id, despatch_unit_cost FROM linnworks.order_item_costs WHERE linnworks_order_id = ?', [$order]) as $r) {
            $out[(string) $r->row_id] = $r->despatch_unit_cost === null ? null : (string) $r->despatch_unit_cost;
        }

        return $out;
    }

    private function item(string $order, int $quantity, string $despatchCost, string $unitCost = '0.0000', ?string $parent = null, bool $service = false): string
    {
        $rowId = (string) Str::uuid();

        DB::table('linnworks.order_items')->insert([
            'id' => (string) Str::uuid(),
            'linnworks_order_id' => $order,
            'row_id' => $rowId,
            'parent_item_id' => $parent,
            'stock_item_id' => (string) Str::uuid(),
            'item_number' => 'N',
            'sku' => 'SKU-' . \mb_substr($rowId, 0, 8),
            'item_source' => 'x',
            'title' => 't',
            'category_id' => (string) Str::uuid(),
            'quantity' => $quantity,
            'price_per_unit' => '1.0000',
            'unit_cost' => $unitCost,
            'despatch_stock_unit_cost' => $despatchCost,
            'discount' => '0', 'tax_rate' => '0', 'cost' => '0', 'cost_inc_tax' => '0', 'sales_tax' => '0',
            'tax_cost_inclusive' => false,
            'discount_value' => '0', 'weight' => '0',
            'channel_sku' => '', 'channel_title' => '',
            'batch_number_scan_required' => false, 'serial_number_scan_required' => false,
            'is_service' => $service, 'is_unlinked' => false,
            'added_date' => '2026-11-01 10:00:00+00',
            'created_at' => '2026-11-01 10:00:00+00', 'updated_at' => '2026-11-01 10:00:00+00',
        ]);

        return $rowId;
    }

    private function order(): string
    {
        $linnworksOrderId = (string) Str::uuid();

        DB::table('linnworks.orders')->insert([
            'id' => (string) Str::uuid(),
            'linnworks_order_id' => $linnworksOrderId,
            'num_order_id' => $this->nextNumOrderId++,
            'processed' => false,
            'last_updated' => '2026-11-01 10:00:00+00',
            'reference_num' => 'A' . $this->nextNumOrderId,
            'external_reference_num' => '',
            'secondary_reference' => null,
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
}

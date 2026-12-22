<?php

declare(strict_types=1);

namespace Tests\Feature\Presentation\Http\Controllers;

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Concerns\SeedsProductProfitOrders;
use Tests\Feature\Concerns\SeedsRelatedLinnworksOrders;
use Tests\Feature\Concerns\SendsRoleTokens;
use Tests\TestCase;

#[CoversNothing]
final class ProductProfitReportRouteTest extends TestCase
{
    use DatabaseTransactions;
    use SeedsProductProfitOrders;
    use SeedsRelatedLinnworksOrders;
    use SendsRoleTokens;

    private const string URL = '/api/reports/product-profit';

    private const string DAY = 'from=2026-11-01&to=2026-11-01';

    private int $nextShopwiredExternalId = 2_142_000_000;

    private int $nextNumOrderId = 960_000_000;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->fakeSupabaseJwks();
    }

    #[Test]
    public function a_skus_row_carries_its_net_sales_cost_and_absorbed_delivery_estimate(): void
    {
        $this->standardDeliveryCosts('3.50');
        $this->order([['sku' => 'PPR-A', 'total' => '30.000000']], ['shipping_total_net' => '0.000000', 'shipping_method' => self::FREE_STANDARD]);
        $this->supplierCost('PPR-A', '12.0000');

        $row = $this->report(['PPR-A'])->json('data.0');

        self::assertSame('PPR-A', $row['sku']);
        self::assertSame('30.00', $row['net_sales']);
        self::assertSame('12.00', $row['cost']);
        self::assertSame('3.50', $row['absorbed_delivery_estimate']);
        self::assertSame('14.50', $row['profit']);
    }

    #[Test]
    public function excluding_the_absorbed_delivery_estimate_zeroes_it_and_leaves_it_out_of_profit(): void
    {
        $this->standardDeliveryCosts('3.50');
        $this->order([['sku' => 'PPR-A', 'total' => '30.000000']], ['shipping_total_net' => '0.000000', 'shipping_method' => self::FREE_STANDARD]);
        $this->supplierCost('PPR-A', '12.0000');

        $row = $this->report(['PPR-A'], 'include_absorbed_delivery_estimate=false')->json('data.0');

        self::assertSame('0.00', $row['absorbed_delivery_estimate']);
        self::assertSame('18.00', $row['profit']);
    }

    #[Test]
    public function the_account_payment_type_counts_only_account_orders(): void
    {
        $this->order([['sku' => 'PPR-A']]);
        $this->order([['sku' => 'PPR-A']], ['payment_method_raw' => 'Admin Order']);

        self::assertSame(2, $this->report(['PPR-A'])->json('data.0.orders'));
        self::assertSame(1, $this->report(['PPR-A'], 'payment_type=account')->json('data.0.orders'));
        self::assertSame(1, $this->report(['PPR-A'], 'payment_type=ACCOUNT')->json('data.0.orders'));
    }

    #[Test]
    public function a_sku_filter_returns_only_that_skus_row(): void
    {
        $this->order([['sku' => 'PPR-A'], ['sku' => 'PPR-B']]);

        self::assertSame(['PPR-A'], \array_column($this->report(['PPR-A'])->json('data'), 'sku'));
    }

    #[Test]
    public function a_to_date_before_the_from_date_is_refused(): void
    {
        $this->asRole('admin')->getJson(self::URL . '?from=2026-11-02&to=2026-11-01')->assertStatus(422);
    }

    #[Test]
    public function a_caller_below_the_staff_tier_is_forbidden(): void
    {
        $this->asRole('guest')->getJson(self::URL . '?' . self::DAY)->assertForbidden();
    }

    #[Test]
    public function a_line_with_no_cost_counts_as_a_line_without_cost(): void
    {
        $this->order([['sku' => 'PPR-A']]);

        $row = $this->report(['PPR-A'])->json('data.0');

        self::assertSame(1, $row['lines_without_cost']);
        self::assertSame('0.00', $row['cost']);
    }

    #[Test]
    public function two_lines_of_one_sku_on_one_order_count_one_order_and_their_summed_units(): void
    {
        $this->order([['sku' => 'PPR-A', 'quantity' => 2], ['sku' => 'PPR-A', 'quantity' => 3]]);

        $row = $this->report(['PPR-A'])->json('data.0');

        self::assertSame(1, $row['orders']);
        self::assertSame(5, $row['units']);
    }

    #[Test]
    public function every_page_carries_the_row_totals_over_every_matched_line(): void
    {
        $this->order([['sku' => 'PPR-A'], ['sku' => 'PPR-B'], ['sku' => 'PPR-C']]);
        $skus = ['PPR-A', 'PPR-B', 'PPR-C'];

        $first = $this->report($skus, 'per_page=2&page=1');
        $second = $this->report($skus, 'per_page=2&page=2');

        self::assertCount(2, $first->json('data'));
        self::assertCount(1, $second->json('data'));
        self::assertSame('30.00', $first->json('row_totals.net_sales'));
        self::assertSame($first->json('row_totals'), $second->json('row_totals'));
        $first->assertJsonPath('meta.total', 3)->assertJsonPath('meta.last_page', 2);
    }

    #[Test]
    public function rows_sort_by_profit_descending_by_default(): void
    {
        $this->order([
            ['sku' => 'PPR-A', 'total' => '5.000000'],
            ['sku' => 'PPR-B', 'total' => '20.000000'],
            ['sku' => 'PPR-C', 'total' => '10.000000'],
        ]);

        $rows = $this->report(['PPR-A', 'PPR-B', 'PPR-C'])->json('data');

        self::assertSame(['20.00', '10.00', '5.00'], \array_column($rows, 'profit'));
    }

    #[Test]
    public function rows_sort_by_sku_ascending_on_request(): void
    {
        $this->order([['sku' => 'PPR-B'], ['sku' => 'PPR-C'], ['sku' => 'PPR-A']]);

        $rows = $this->report(['PPR-A', 'PPR-B', 'PPR-C'], 'sort_by=sku&sort_direction=asc')->json('data');

        self::assertSame(['PPR-A', 'PPR-B', 'PPR-C'], \array_column($rows, 'sku'));
    }

    /** @return iterable<string, array{string, string, list<string>}> */
    public static function sorts(): iterable
    {
        yield 'profit asc' => ['profit', 'asc', ['PPR-ZERO', 'PPR-C', 'PPR-A', 'PPR-B']];
        yield 'profit desc' => ['profit', 'desc', ['PPR-B', 'PPR-A', 'PPR-C', 'PPR-ZERO']];
        yield 'net_sales asc' => ['net_sales', 'asc', ['PPR-ZERO', 'PPR-B', 'PPR-A', 'PPR-C']];
        yield 'net_sales desc' => ['net_sales', 'desc', ['PPR-C', 'PPR-A', 'PPR-B', 'PPR-ZERO']];
        yield 'units asc' => ['units', 'asc', ['PPR-A', 'PPR-ZERO', 'PPR-C', 'PPR-B']];
        yield 'units desc' => ['units', 'desc', ['PPR-B', 'PPR-C', 'PPR-A', 'PPR-ZERO']];
        yield 'margin_pct asc' => ['margin_pct', 'asc', ['PPR-C', 'PPR-A', 'PPR-B', 'PPR-ZERO']];
        yield 'margin_pct desc' => ['margin_pct', 'desc', ['PPR-B', 'PPR-A', 'PPR-C', 'PPR-ZERO']];
        yield 'sku asc' => ['sku', 'asc', ['PPR-A', 'PPR-B', 'PPR-C', 'PPR-ZERO']];
        yield 'sku desc' => ['sku', 'desc', ['PPR-ZERO', 'PPR-C', 'PPR-B', 'PPR-A']];
    }

    /**
     * @param list<string> $expected
     */
    #[Test]
    #[DataProvider('sorts')]
    public function rows_come_back_in_the_requested_order(string $sortBy, string $direction, array $expected): void
    {
        $this->order([
            ['sku' => 'PPR-A', 'total' => '40.000000', 'quantity' => 1],
            ['sku' => 'PPR-B', 'total' => '30.000000', 'quantity' => 5],
            ['sku' => 'PPR-C', 'total' => '50.000000', 'quantity' => 2],
            ['sku' => 'PPR-ZERO', 'total' => '0.000000', 'quantity' => 1],
        ]);
        $this->supplierCost('PPR-A', '20.0000');
        $this->supplierCost('PPR-B', '1.0000');
        $this->supplierCost('PPR-C', '20.0000');

        $rows = $this->report(['PPR-A', 'PPR-B', 'PPR-C', 'PPR-ZERO'], "sort_by={$sortBy}&sort_direction={$direction}")->json('data');

        self::assertSame($expected, \array_column($rows, 'sku'));
    }

    #[Test]
    public function a_page_size_over_one_thousand_is_refused(): void
    {
        $this->asRole('admin')->getJson(self::URL . '?' . self::DAY . '&per_page=1001')->assertStatus(422);
    }

    #[Test]
    public function an_unknown_sort_field_is_refused(): void
    {
        $this->asRole('admin')->getJson(self::URL . '?' . self::DAY . '&sort_by=title')->assertStatus(422);
    }

    #[Test]
    public function a_skus_title_is_its_most_recently_placed_lines_title(): void
    {
        $this->order([['sku' => 'PPR-A', 'title' => 'New']], ['order_placed_at' => '2026-11-01 10:00:00+00']);
        $this->order([['sku' => 'PPR-A', 'title' => 'Old']], ['order_placed_at' => '2026-10-01 10:00:00+00']);

        $response = $this->asRole('admin')->getJson(self::URL . '?from=2026-10-01&to=2026-11-01&skus[]=PPR-A')->assertOk();

        self::assertSame('New', $response->json('data.0.title'));
    }

    #[Test]
    public function the_row_totals_count_an_order_holding_two_skus_once(): void
    {
        $this->order([['sku' => 'PPR-A', 'total' => '30.000000'], ['sku' => 'PPR-B', 'total' => '10.000000']]);

        $totals = $this->report(['PPR-A', 'PPR-B'])->json('row_totals');

        self::assertSame(1, $totals['orders']);
        self::assertSame('40.00', $totals['net_sales']);
    }

    #[Test]
    public function the_margin_is_profit_over_net_sales_as_a_percentage(): void
    {
        $this->order([['sku' => 'PPR-A', 'total' => '30.000000']]);
        $this->supplierCost('PPR-A', '12.0000');

        $row = $this->report(['PPR-A'])->json('data.0');

        self::assertSame('18.00', $row['profit']);
        self::assertSame('60.00', $row['margin_pct']);
    }

    #[Test]
    public function a_zero_sales_sku_sorts_last_by_margin_with_a_null_margin(): void
    {
        $this->order([['sku' => 'PPR-ZERO', 'total' => '0.000000'], ['sku' => 'PPR-A', 'total' => '30.000000']]);
        $this->supplierCost('PPR-A', '12.0000');

        $rows = $this->report(['PPR-ZERO', 'PPR-A'], 'sort_by=margin_pct&sort_direction=desc')->json('data');

        self::assertSame(['PPR-A', 'PPR-ZERO'], \array_column($rows, 'sku'));
        self::assertSame(['60.00', null], \array_column($rows, 'margin_pct'));
    }

    #[Test]
    public function the_date_range_is_in_london_calendar_days(): void
    {
        $this->order([['sku' => 'PPR-A']], ['order_placed_at' => '2026-05-31 23:30:00+00']);

        $june = $this->asRole('admin')->getJson(self::URL . '?from=2026-06-01&to=2026-06-01&skus[]=PPR-A')->assertOk();
        $may = $this->asRole('admin')->getJson(self::URL . '?from=2026-05-31&to=2026-05-31&skus[]=PPR-A')->assertOk();

        self::assertSame(['PPR-A'], \array_column($june->json('data'), 'sku'));
        self::assertSame([], $may->json('data'));
    }

    #[Test]
    public function a_skus_cost_is_its_lines_linnworks_despatch_cost(): void
    {
        [$externalId, $lines] = $this->order([['sku' => 'PPR-D', 'total' => '20.000000']]);
        $this->linnworksItem($this->linnworksOrder((string) $externalId, 'LW'), 'PPR-D', '7.4500');
        $lineCost = DB::selectOne(
            'SELECT unit_cost::text AS unit_cost, cost_source FROM catalog.order_line_costs WHERE shopwired_order_line_id = ?',
            [$lines['PPR-D']],
        );
        self::assertNotNull($lineCost);

        $row = $this->report(['PPR-D'])->json('data.0');

        self::assertSame('linnworks_despatch', $lineCost->cost_source);
        self::assertSame(0, \bccomp($lineCost->unit_cost, '7.45', 20));
        self::assertSame('PPR-D', $row['sku']);
        self::assertSame('7.45', $row['cost']);
    }

    #[Test]
    public function one_statement_reads_the_sale_lines_and_the_ranged_costs(): void
    {
        $this->order([['sku' => 'PPR-A']]);
        $this->supplierCost('PPR-A', '2.0000');
        $statements = [];
        DB::listen(static function (QueryExecuted $query) use (&$statements): void {
            $statements[] = $query->sql;
        });

        $row = $this->report(['PPR-A'])->json('data.0');

        self::assertSame(['10.00', '2.00'], [$row['net_sales'], $row['cost']]);
        self::assertCount(1, \array_filter($statements, static fn(string $sql): bool => \str_contains($sql, 'catalog.')));
        self::assertCount(1, \array_filter($statements, static fn(string $sql): bool => \str_contains($sql, 'catalog.product_profit_report(')));
    }

    #[Test]
    public function a_line_refund_without_a_return_is_deducted_net_of_vat(): void
    {
        [$order, $item] = $this->linnworksLine('PPR-R', '50.000000', 1, '30.0000');
        $without = $this->report(['PPR-R'])->json('data.0');

        $this->itemRefund($order, $item, '12.00');
        $row = $this->report(['PPR-R'])->json('data.0');

        self::assertSame('10.00', $row['refunds']);
        self::assertSame('10.00', \bcsub($without['profit'], $row['profit'], 2));
        self::assertSame($without['units'], $row['units']);
        self::assertSame($without['net_sales'], $row['net_sales']);
    }

    #[Test]
    public function a_fully_refunded_returned_unit_drops_out_and_its_linked_refund_is_not_deducted(): void
    {
        [$order, $item] = $this->linnworksLine('PPR-R', '100.000000', 2, '20.0000');
        $this->itemReturn($order, $item, 'RETURN', refundRowId: $this->itemRefund($order, $item, '60.00'));

        $row = $this->report(['PPR-R'])->json('data.0');

        self::assertSame(1, $row['units']);
        self::assertSame('50.00', $row['net_sales']);
        self::assertSame('20.00', $row['cost']);
        self::assertSame('0.00', $row['refunds']);
        self::assertSame('30.00', $row['profit']);
    }

    #[Test]
    public function a_partly_refunded_returned_unit_stays_and_its_linked_refund_is_deducted_net_of_vat(): void
    {
        [$order, $item] = $this->linnworksLine('PPR-R', '100.000000', 2, '20.0000');
        $without = $this->report(['PPR-R'])->json('data.0');

        $this->itemReturn($order, $item, 'RETURN', refundRowId: $this->itemRefund($order, $item, '36.00'));
        $row = $this->report(['PPR-R'])->json('data.0');

        self::assertSame('30.00', $row['refunds']);
        foreach (['units', 'net_sales', 'cost', 'absorbed_delivery_estimate'] as $field) {
            self::assertSame($without[$field], $row[$field], $field);
        }
        self::assertSame('30.00', \bcsub($without['profit'], $row['profit'], 2));
    }

    #[Test]
    public function a_returned_unit_with_no_linked_refund_drops_out(): void
    {
        [$order, $item] = $this->linnworksLine('PPR-R', '100.000000', 2, '20.0000');
        $this->itemReturn($order, $item, 'RETURN');

        $row = $this->report(['PPR-R'])->json('data.0');

        self::assertSame(1, $row['units']);
        self::assertSame('50.00', $row['net_sales']);
        self::assertSame('20.00', $row['cost']);
        self::assertSame('0.00', $row['refunds']);
    }

    #[Test]
    public function a_refund_of_the_price_charged_is_full_when_its_net_re_grosses_a_penny_over(): void
    {
        [$order, $item] = $this->linnworksLine('PPR-R', '8.330000', 1, '3.0000');
        $this->itemReturn($order, $item, 'RETURN', refundRowId: $this->itemRefund($order, $item, '9.99'));

        $row = $this->report(['PPR-R'])->json('data.0');

        self::assertSame(0, $row['units']);
        self::assertSame('0.00', $row['refunds']);
    }

    #[Test]
    public function returns_sharing_one_refund_are_judged_on_their_units_together(): void
    {
        [$order, $item] = $this->linnworksLine('PPR-R', '100.000000', 2, '20.0000');
        $without = $this->report(['PPR-R'])->json('data.0');

        $refund = $this->itemRefund($order, $item, '60.00');
        $this->itemReturn($order, $item, 'RETURN', refundRowId: $refund);
        $this->itemReturn($order, $item, 'RETURN', refundRowId: $refund);
        $row = $this->report(['PPR-R'])->json('data.0');

        self::assertSame($without['units'], $row['units']);
        self::assertSame($without['net_sales'], $row['net_sales']);
        self::assertSame('50.00', $row['refunds']);
    }

    #[Test]
    public function a_return_linked_to_a_refund_off_its_line_drops_out(): void
    {
        [$order, $item] = $this->linnworksLine('PPR-R', '100.000000', 2, '20.0000');
        $this->itemReturn($order, $item, 'RETURN', refundRowId: $this->itemRefund($order, null, '36.00'));

        $row = $this->report(['PPR-R'])->json('data.0');

        self::assertSame(1, $row['units']);
        self::assertSame('0.00', $row['refunds']);
    }

    #[Test]
    public function an_exchanged_unit_stands(): void
    {
        [$order, $item] = $this->linnworksLine('PPR-R', '50.000000', 1, '20.0000');
        [$codedOrder, $codedItem] = $this->linnworksLine('PPR-S', '50.000000', 1, '20.0000');
        $without = $this->report(['PPR-R', 'PPR-S'])->json('data');

        $this->itemReturn($order, $item, 'EXCHANGE');
        $this->itemReturn($codedOrder, $codedItem, '1');

        self::assertSame($without, $this->report(['PPR-R', 'PPR-S'])->json('data'));
    }

    #[Test]
    public function resends_bookings_unactioned_refunds_and_refunds_without_an_item_change_nothing(): void
    {
        [$order, $item] = $this->linnworksLine('PPR-R', '50.000000', 1, '20.0000');
        $without = $this->report(['PPR-R'])->json('data.0');

        $this->itemReturn($order, $item, 'RESEND');
        $this->itemReturn($order, $item, 'RETURNBOOKING');
        $this->itemRefund($order, $item, '12.00', actioned: false);
        $this->itemRefund($order, null, '6.00');
        $row = $this->report(['PPR-R'])->json('data.0');

        foreach (['units', 'net_sales', 'cost', 'profit'] as $field) {
            self::assertSame($without[$field], $row[$field], $field);
        }
        self::assertSame('0.00', $row['refunds']);
    }

    #[Test]
    public function returned_units_on_a_linnworks_line_fill_its_shopwired_lines_in_turn(): void
    {
        [$externalId] = $this->order([['sku' => 'PPR-R', 'quantity' => 1], ['sku' => 'PPR-R', 'quantity' => 2]]);
        $order = $this->linnworksOrder((string) $externalId, 'LW' . $externalId);
        $this->itemReturn($order, $this->linnworksItem($order, 'PPR-R', '5.0000', 3), 'RETURN', 2);

        $row = $this->report(['PPR-R'])->json('data.0');

        self::assertSame(1, $row['units']);
        self::assertSame('5.00', $row['cost']);
    }

    #[Test]
    public function a_refund_created_after_the_range_counts_in_its_orders_range(): void
    {
        [$order, $item] = $this->linnworksLine('PPR-R', '50.000000', 1, '20.0000');
        $this->itemRefund($order, $item, '12.00', createDate: '2026-12-15 10:00:00+00');

        self::assertSame('10.00', $this->report(['PPR-R'])->json('data.0.refunds'));
    }

    #[Test]
    public function the_row_totals_refunds_are_the_sum_of_the_rows_refunds(): void
    {
        [$order, $item] = $this->linnworksLine('PPR-R', '50.000000', 1, '20.0000');
        $this->itemRefund($order, $item, '12.00');
        [$otherOrder, $otherItem] = $this->linnworksLine('PPR-S', '30.000000', 1, '10.0000');
        $this->itemRefund($otherOrder, $otherItem, '6.00');

        $response = $this->report(['PPR-R', 'PPR-S']);

        self::assertSame(['10.00', '5.00'], \array_column($response->json('data'), 'refunds'));
        self::assertSame('15.00', $response->json('row_totals.refunds'));
        self::assertSame('35.00', $response->json('row_totals.profit'));
    }

    #[Test]
    public function returns_and_refunds_on_an_order_already_excluded_as_refunded_change_nothing(): void
    {
        $this->linnworksLine('PPR-R', '50.000000', 1, '20.0000');
        [$order, $item] = $this->linnworksLine('PPR-R', '40.000000', 1, '15.0000', ['lifecycle_status' => 'refunded']);
        $without = $this->report(['PPR-R']);

        $this->itemReturn($order, $item, 'RETURN', refundRowId: $this->itemRefund($order, $item, '48.00'));
        $this->itemRefund($order, $item, '6.00');
        $with = $this->report(['PPR-R']);

        self::assertSame('30.00', $without->json('data.0.profit'));
        self::assertSame($without->json('data'), $with->json('data'));
        self::assertSame($without->json('row_totals'), $with->json('row_totals'));
    }

    /**
     * A ShopWired order of one line of the SKU and its direct Linnworks order's line at the despatch unit cost.
     *
     * @param array<string, string|null> $overrides shopwired.orders columns
     *
     * @return array{string, string} the Linnworks order id and its line's row id
     */
    private function linnworksLine(string $sku, string $total, int $quantity, string $unitCost, array $overrides = []): array
    {
        [$externalId] = $this->order([['sku' => $sku, 'total' => $total, 'quantity' => $quantity]], $overrides);
        $order = $this->linnworksOrder((string) $externalId, 'LW' . $externalId);

        return [$order, $this->linnworksItem($order, $sku, $unitCost, $quantity)];
    }

    /**
     * @param list<string> $skus
     *
     * @return TestResponse<JsonResponse>
     */
    private function report(array $skus, string $query = ''): TestResponse
    {
        $skuQuery = \implode('&', \array_map(static fn(string $sku): string => 'skus[]=' . \rawurlencode($sku), $skus));

        return $this->asRole('admin')
            ->getJson(self::URL . '?' . self::DAY . '&' . $skuQuery . ($query === '' ? '' : '&' . $query))
            ->assertOk();
    }
}

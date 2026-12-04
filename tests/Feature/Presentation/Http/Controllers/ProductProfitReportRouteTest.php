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
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Concerns\SeedsProductProfitOrders;
use Tests\Feature\Concerns\SeedsRelatedLinnworksOrders;
use Tests\Feature\Concerns\SendsRoleTokens;
use Tests\TestCase;

/**
 * Every request names its SKUs, all prefixed `PPR-`, so rows from the seeded snapshot never match.
 */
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
        $this->asRole('standard')->getJson(self::URL . '?from=2026-11-02&to=2026-11-01')->assertStatus(422);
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
    public function every_page_carries_the_totals_over_every_matched_line(): void
    {
        $this->order([['sku' => 'PPR-A'], ['sku' => 'PPR-B'], ['sku' => 'PPR-C']]);
        $skus = ['PPR-A', 'PPR-B', 'PPR-C'];

        $first = $this->report($skus, 'per_page=2&page=1');
        $second = $this->report($skus, 'per_page=2&page=2');

        self::assertCount(2, $first->json('data'));
        self::assertCount(1, $second->json('data'));
        self::assertSame('30.00', $first->json('totals.net_sales'));
        self::assertSame($first->json('totals'), $second->json('totals'));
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

    #[Test]
    public function a_page_size_over_one_thousand_is_refused(): void
    {
        $this->asRole('standard')->getJson(self::URL . '?' . self::DAY . '&per_page=1001')->assertStatus(422);
    }

    #[Test]
    public function an_unknown_sort_field_is_refused(): void
    {
        $this->asRole('standard')->getJson(self::URL . '?' . self::DAY . '&sort_by=title')->assertStatus(422);
    }

    #[Test]
    public function a_skus_title_is_its_most_recently_placed_lines_title(): void
    {
        $this->order([['sku' => 'PPR-A', 'title' => 'New']], ['order_placed_at' => '2026-11-01 10:00:00+00']);
        $this->order([['sku' => 'PPR-A', 'title' => 'Old']], ['order_placed_at' => '2026-10-01 10:00:00+00']);

        $response = $this->asRole('standard')->getJson(self::URL . '?from=2026-10-01&to=2026-11-01&skus[]=PPR-A')->assertOk();

        self::assertSame('New', $response->json('data.0.title'));
    }

    #[Test]
    public function the_totals_count_an_order_holding_two_skus_once(): void
    {
        $this->order([['sku' => 'PPR-A', 'total' => '30.000000'], ['sku' => 'PPR-B', 'total' => '10.000000']]);

        $totals = $this->report(['PPR-A', 'PPR-B'])->json('totals');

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

        $june = $this->asRole('standard')->getJson(self::URL . '?from=2026-06-01&to=2026-06-01&skus[]=PPR-A')->assertOk();
        $may = $this->asRole('standard')->getJson(self::URL . '?from=2026-05-31&to=2026-05-31&skus[]=PPR-A')->assertOk();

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

        $this->report(['PPR-A']);

        $reading = \array_values(\array_filter(
            $statements,
            static fn(string $sql): bool => \str_contains($sql, 'catalog.product_profit_sale_lines')
                || \str_contains($sql, 'catalog.order_line_costs_between'),
        ));
        self::assertCount(1, $reading);
        self::assertStringContainsString('catalog.product_profit_sale_lines', $reading[0]);
        self::assertStringContainsString('catalog.order_line_costs_between', $reading[0]);
    }

    /**
     * @param list<string> $skus
     *
     * @return TestResponse<JsonResponse>
     */
    private function report(array $skus, string $query = ''): TestResponse
    {
        $skuQuery = \implode('&', \array_map(static fn(string $sku): string => 'skus[]=' . \rawurlencode($sku), $skus));

        return $this->asRole('standard')
            ->getJson(self::URL . '?' . self::DAY . '&' . $skuQuery . ($query === '' ? '' : '&' . $query))
            ->assertOk();
    }
}

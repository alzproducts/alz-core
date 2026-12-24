<?php

declare(strict_types=1);

namespace Tests\Feature\Presentation\Http\Controllers;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\JsonResponse;
use Illuminate\Testing\TestResponse;
use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Concerns\SeedsProductProfitOrders;
use Tests\Feature\Concerns\SeedsRelatedLinnworksOrders;
use Tests\Feature\Concerns\SeedsShopwiredProductSkus;
use Tests\Feature\Concerns\SendsRoleTokens;
use Tests\TestCase;

#[CoversNothing]
final class ProductProfitExceptionsRouteTest extends TestCase
{
    use DatabaseTransactions;
    use SeedsProductProfitOrders;
    use SeedsRelatedLinnworksOrders;
    use SeedsShopwiredProductSkus;
    use SendsRoleTokens;

    private const string REPORT_URL = '/api/reports/product-profit';

    private const string URL = self::REPORT_URL . '/exceptions';

    private const string CUSTOM_PRODUCT_SKU = '1005684';

    /** A day no seeded order is placed on, so the test's own orders are the only ones in range. */
    private const string DAY = '2031-02-03';

    private const string PLACED_AT = self::DAY . ' 10:00:00+00';

    private int $nextShopwiredExternalId = 2_145_000_000;

    private int $nextNumOrderId = 990_000_000;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->fakeSupabaseJwks();
    }

    #[Test]
    public function a_sale_matching_no_linnworks_order_is_listed_with_its_line_details(): void
    {
        $externalId = $this->sale([['sku' => 'PPE-A', 'title' => 'Grab rail', 'quantity' => 2, 'total' => '30.000000']]);

        self::assertSame([[
            'order_reference' => $externalId - 2_100_000_000,
            'order_external_id' => $externalId,
            'placed_at' => self::DAY . 'T10:00:00+00:00',
            'sku' => 'PPE-A',
            'title' => 'Grab rail',
            'quantity' => 2,
            'net_sales' => '30.00',
            'reasons' => ['no_linnworks_order'],
        ]], $this->exceptions()->json('data'));
    }

    #[Test]
    public function a_matched_order_without_the_sku_and_no_stock_item_of_it_is_no_matching_line(): void
    {
        $this->linnworksItem($this->linnworksOrderOf($this->sale([['sku' => 'PPE-A']])), 'PPE-OTHER', '3.0000');

        self::assertSame(['PPE-A' => ['no_matching_line']], $this->reasonsBySku());
    }

    #[Test]
    public function a_sku_held_by_two_stock_items_has_no_fallback_so_is_no_matching_line(): void
    {
        $this->linnworksOrderOf($this->sale([['sku' => 'PPE-A']]));
        $this->supplierCost('PPE-A', '3.0000');
        $this->supplierCost('PPE-A', '4.0000');

        self::assertSame(['PPE-A' => ['no_matching_line']], $this->reasonsBySku());
    }

    #[Test]
    public function a_matched_line_with_no_despatch_cost_and_no_supplier_price_is_no_cost(): void
    {
        $stockItemId = $this->supplierCost('PPE-A', '0.0000');
        $this->linnworksItem($this->linnworksOrderOf($this->sale([['sku' => 'PPE-A']])), 'PPE-A', '0.0000', stockItemId: $stockItemId);

        self::assertSame(['PPE-A' => ['no_cost']], $this->reasonsBySku());
    }

    #[Test]
    public function an_unmatched_line_whose_stock_item_has_no_supplier_price_is_no_cost(): void
    {
        $this->linnworksOrderOf($this->sale([['sku' => 'PPE-A']]));
        $this->supplierCost('PPE-A', '0.0000');

        self::assertSame(['PPE-A' => ['no_cost']], $this->reasonsBySku());
    }

    #[Test]
    public function a_renamed_sku_whose_stock_item_has_no_supplier_cost_is_listed_as_no_cost(): void
    {
        $this->product('PPE-NEW', 'Renamed product');
        $this->skuChange('PPE-OLD', 'PPE-NEW');
        $this->supplierCost('PPE-NEW', '0.0000');
        $this->linnworksOrderOf($this->sale([['sku' => 'PPE-OLD']]));

        self::assertSame(['PPE-OLD' => ['no_cost']], $this->reasonsBySku());
    }

    #[Test]
    public function the_custom_product_is_listed_as_never_costed(): void
    {
        $order = $this->linnworksOrderOf($this->sale([['sku' => self::CUSTOM_PRODUCT_SKU]]));
        $this->linnworksItem($order, self::CUSTOM_PRODUCT_SKU, '3.0000');

        self::assertSame(['custom_product'], $this->exceptions()->json('data.0.reasons'));
    }

    #[Test]
    public function a_costed_line_whose_sale_reaches_an_unclassified_order_is_listed_for_that_alone(): void
    {
        $order = $this->linnworksOrderOf($this->sale([['sku' => 'PPE-A']]));
        $this->linnworksItem($order, 'PPE-A', '3.0000');
        $this->relation('Order item replacement', $order, $this->linnworksOrder(null, 'NEW'));

        self::assertSame(['PPE-A' => ['unclassified_related_order']], $this->reasonsBySku());
    }

    #[Test]
    public function an_uncosted_line_whose_sale_reaches_an_unclassified_order_has_both_reasons(): void
    {
        $order = $this->linnworksOrderOf($this->sale([['sku' => 'PPE-A']]));
        $this->relation('Order item replacement', $order, $this->linnworksOrder(null, 'NEW'));

        self::assertSame(['PPE-A' => ['no_matching_line', 'unclassified_related_order']], $this->reasonsBySku());
    }

    #[Test]
    public function a_line_costed_from_its_despatch_with_only_classified_orders_is_not_listed(): void
    {
        $order = $this->linnworksOrderOf($this->sale([['sku' => 'PPE-A'], ['sku' => 'PPE-B']]));
        $this->linnworksItem($order, 'PPE-A', '3.0000');
        $this->relation(self::RESEND, $order, $this->linnworksOrder(null, 'NEW'));

        self::assertSame(['PPE-B' => ['no_matching_line']], $this->reasonsBySku());
    }

    #[Test]
    public function the_account_payment_type_lists_only_account_orders_lines(): void
    {
        $this->sale([['sku' => 'PPE-CHECKOUT']]);
        $this->sale([['sku' => 'PPE-ACCOUNT']], ['payment_method_raw' => 'Admin Order']);

        self::assertSame(['PPE-ACCOUNT', 'PPE-CHECKOUT'], \array_keys($this->reasonsBySku()));
        self::assertSame(['PPE-ACCOUNT'], \array_keys($this->reasonsBySku('payment_type=ACCOUNT')));
        self::assertSame(['PPE-ACCOUNT'], \array_keys($this->reasonsBySku('payment_type=account')));
    }

    #[Test]
    public function without_unclassified_orders_the_list_counts_the_reports_lines_without_cost(): void
    {
        $this->sale([['sku' => 'PPE-A'], ['sku' => 'PPE-A'], ['sku' => self::CUSTOM_PRODUCT_SKU]]);
        $order = $this->linnworksOrderOf($this->sale([['sku' => 'PPE-A'], ['sku' => 'PPE-B'], ['sku' => 'PPE-C']]));
        $this->linnworksItem($order, 'PPE-A', '3.0000');
        $this->linnworksItem($order, 'PPE-C', '0.0000');

        $total = $this->exceptions()->json('meta.total');

        self::assertSame(5, $total);
        self::assertSame($total, $this->read(self::REPORT_URL)->json('row_totals.lines_without_cost'));
    }

    #[Test]
    public function a_sku_filter_lists_only_that_skus_lines(): void
    {
        $this->sale([['sku' => 'PPE-A'], ['sku' => 'PPE-B']]);

        self::assertSame(['PPE-B'], \array_keys($this->reasonsBySku('skus[]=PPE-B')));
    }

    #[Test]
    public function a_sku_filter_lists_the_lines_sold_under_the_skus_old_name(): void
    {
        $this->product('PPE-NEW', 'Renamed product');
        $this->skuChange('PPE-OLD', 'PPE-NEW');
        $this->sale([['sku' => 'PPE-OLD'], ['sku' => 'PPE-NEW'], ['sku' => 'PPE-B']]);

        self::assertSame(['PPE-NEW', 'PPE-OLD'], \array_keys($this->reasonsBySku('skus[]=PPE-NEW')));
        self::assertSame(2, $this->read(self::REPORT_URL, 'skus[]=PPE-NEW')->json('data.0.lines_without_cost'));
    }

    #[Test]
    public function pages_run_from_the_latest_sale_and_a_page_past_the_last_keeps_the_total(): void
    {
        $this->sale([['sku' => 'PPE-EARLY']], ['order_placed_at' => self::DAY . ' 08:00:00+00']);
        $this->sale([['sku' => 'PPE-LATE']], ['order_placed_at' => self::DAY . ' 12:00:00+00']);
        $this->sale([['sku' => 'PPE-MID']]);

        $first = $this->exceptions('per_page=2&page=1');
        $third = $this->exceptions('per_page=2&page=3');

        self::assertSame(['PPE-LATE', 'PPE-MID'], \array_column($first->json('data'), 'sku'));
        $first->assertJsonPath('meta.total', 3)->assertJsonPath('meta.last_page', 2);
        self::assertSame([], $third->json('data'));
        $third->assertJsonPath('meta.total', 3);
    }

    #[Test]
    public function a_to_date_before_the_from_date_is_refused(): void
    {
        $this->asRole('admin')->getJson(self::URL . '?from=2026-11-02&to=2026-11-01')->assertStatus(422);
    }

    #[Test]
    public function a_role_below_admin_is_forbidden(): void
    {
        $this->asRole('manager')->getJson(self::URL . '?from=' . self::DAY . '&to=' . self::DAY)->assertForbidden();
    }

    /**
     * @param list<array{sku: string, total?: string, quantity?: int, title?: string}> $lines
     * @param array<string, string|null> $overrides shopwired.orders columns
     *
     * @return int the order's external id
     */
    private function sale(array $lines, array $overrides = []): int
    {
        return $this->order($lines, ['order_placed_at' => self::PLACED_AT, ...$overrides])[0];
    }

    private function linnworksOrderOf(int $externalId): string
    {
        return $this->linnworksOrder((string) $externalId, 'LW' . $externalId);
    }

    /**
     * @return array<string, list<string>> each listed line's reasons by SKU, in SKU order
     */
    private function reasonsBySku(string $query = ''): array
    {
        $reasons = \array_column($this->exceptions($query)->json('data'), 'reasons', 'sku');
        \ksort($reasons);

        return $reasons;
    }

    /**
     * @return TestResponse<JsonResponse>
     */
    private function exceptions(string $query = ''): TestResponse
    {
        return $this->read(self::URL, $query);
    }

    /**
     * @return TestResponse<JsonResponse>
     */
    private function read(string $url, string $query = ''): TestResponse
    {
        return $this->asRole('admin')
            ->getJson($url . '?from=' . self::DAY . '&to=' . self::DAY . ($query === '' ? '' : '&' . $query))
            ->assertOk();
    }
}

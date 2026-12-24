<?php

declare(strict_types=1);

namespace Tests\Feature\Presentation\Http\Controllers;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Concerns\SeedsProductProfitOrders;
use Tests\Feature\Concerns\SeedsShopwiredProductSkus;
use Tests\Feature\Concerns\SendsRoleTokens;
use Tests\TestCase;

#[CoversNothing]
final class ProductProfitByProductReportRouteTest extends TestCase
{
    use DatabaseTransactions;
    use SeedsProductProfitOrders;
    use SeedsShopwiredProductSkus;
    use SendsRoleTokens;

    private const string SKU_URL = '/api/reports/product-profit';

    private const string PRODUCT_URL = '/api/reports/product-profit/products';

    /** A day no seeded order or spend reaches, so an unfiltered report holds only what a test stores. */
    private const string DAY = '2031-03-01';

    private const int CHAIR = 2_145_900_001;

    private const int TABLE = 2_145_900_002;

    private const int LAMP = 2_145_900_003;

    private int $nextShopwiredExternalId = 2_145_000_000;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->fakeSupabaseJwks();
    }

    #[Test]
    public function two_skus_of_one_product_share_a_row_whose_margin_is_summed_profit_over_summed_net_sales(): void
    {
        $this->sale([
            ['sku' => 'PPP-RED', 'total' => '100.000000', 'product_id' => self::CHAIR],
            ['sku' => 'PPP-BLUE', 'total' => '50.000000', 'product_id' => self::CHAIR],
        ]);
        $this->supplierCost('PPP-RED', '60.0000');
        $this->supplierCost('PPP-BLUE', '45.0000');

        $rows = $this->products()->json('data');

        self::assertCount(1, $rows);
        self::assertSame(self::CHAIR, $rows[0]['shopwired_product_id']);
        self::assertSame(2, $rows[0]['sku_count']);
        self::assertSame(['150.00', '45.00', '30.00'], [$rows[0]['net_sales'], $rows[0]['profit'], $rows[0]['margin_pct']]);
    }

    #[Test]
    public function an_order_holding_both_skus_of_a_product_counts_once(): void
    {
        foreach (\range(1, 2) as $ignored) {
            $this->sale([
                ['sku' => 'PPP-RED', 'product_id' => self::CHAIR],
                ['sku' => 'PPP-BLUE', 'product_id' => self::CHAIR],
            ]);
        }

        $row = $this->products()->json('data.0');

        self::assertSame(2, $row['orders']);
        self::assertSame(4, $row['units']);
    }

    #[Test]
    public function a_sku_filter_keeps_only_that_skus_lines_and_spend_in_its_products_row(): void
    {
        $this->sale([
            ['sku' => 'PPP-RED', 'total' => '100.000000', 'product_id' => self::CHAIR],
            ['sku' => 'PPP-BLUE', 'total' => '50.000000', 'product_id' => self::CHAIR],
        ]);
        $this->adSpend('ppp-red', '3.000000');
        $this->adSpend('ppp-blue', '7.000000');

        $response = $this->products('skus[]=PPP-BLUE');
        $rows = $response->json('data');

        self::assertCount(1, $rows);
        self::assertSame([1, 1, '50.00', '7.00', '43.00'], [
            $rows[0]['sku_count'], $rows[0]['units'], $rows[0]['net_sales'], $rows[0]['ad_spend'], $rows[0]['profit'],
        ]);
        self::assertNull($response->json('unattributed_ad_spend'));
    }

    /** @return iterable<string, array{string, int}> */
    public static function requests(): iterable
    {
        yield 'no filters' => ['', 3];
        yield 'one SKU' => ['skus[]=PPP-RED', 1];
        yield 'account orders' => ['payment_type=account', 2];
        yield 'one platform, no delivery' => ['ad_platforms[]=bing&include_absorbed_delivery_estimate=0', 2];
        yield 'a page past the last' => ['page=9', 0];
    }

    #[Test]
    #[DataProvider('requests')]
    public function the_totals_equal_the_sku_reports_totals_for_the_same_request(string $query, int $expectedRows): void
    {
        $this->standardDeliveryCosts('3.50');
        $this->sale(
            [
                ['sku' => 'PPP-RED', 'total' => '30.005000', 'product_id' => self::CHAIR],
                ['sku' => 'PPP-BLUE', 'total' => '10.005000', 'product_id' => self::CHAIR],
                ['sku' => 'PPP-TABLE', 'total' => '20.000000', 'product_id' => self::TABLE],
            ],
            ['shipping_total_net' => '0.000000', 'shipping_method' => self::FREE_STANDARD],
        );
        $this->sale([['sku' => 'PPP-RED', 'total' => '15.000000', 'product_id' => self::CHAIR]], ['payment_method_raw' => 'Admin Order']);
        $this->supplierCost('PPP-RED', '4.0050');
        $this->product('PPP-UNSOLD', 'Unsold product');
        $this->adSpend('ppp-red', '1.255000');
        $this->adSpend('ppp-blue', '2.005000');
        $this->adSpend('ppp-unsold', '4.000000');
        $this->adSpend('ppp-no-such-sku', '6.000000');

        $products = $this->products($query);
        $skus = $this->skus($query);

        self::assertCount($expectedRows, $products->json('data'));
        self::assertGreaterThan(0, $skus->json('row_totals.orders'));
        self::assertSame($skus->json('row_totals'), $products->json('row_totals'));
        self::assertSame($skus->json('unattributed_ad_spend'), $products->json('unattributed_ad_spend'));
    }

    #[Test]
    public function a_products_ad_spend_is_rounded_once_after_summing_its_skus(): void
    {
        $this->sale([
            ['sku' => 'PPP-RED', 'product_id' => self::CHAIR],
            ['sku' => 'PPP-BLUE', 'product_id' => self::CHAIR],
        ]);
        $this->adSpend('ppp-red', '1.255000');
        $this->adSpend('ppp-blue', '2.005000');

        self::assertSame('3.26', $this->products()->json('data.0.ad_spend'));
    }

    #[Test]
    public function a_row_has_the_products_current_title_or_its_latest_sale_lines_when_the_product_is_gone(): void
    {
        $current = $this->product('PPP-RED', 'Current title');
        $this->sale([['sku' => 'PPP-RED', 'title' => 'Title when sold', 'total' => '50.000000', 'product_id' => $current]]);
        $this->sale(
            [['sku' => 'PPP-BLUE', 'title' => 'Newer title', 'product_id' => self::TABLE]],
            ['order_placed_at' => self::DAY . ' 12:00:00+00'],
        );
        $this->sale([['sku' => 'PPP-GREEN', 'title' => 'Older title', 'product_id' => self::TABLE]]);

        self::assertSame(['Current title', 'Newer title'], \array_column($this->products()->json('data'), 'title'));
    }

    #[Test]
    public function a_relisted_skus_sales_split_by_product_and_its_spend_goes_to_the_latest(): void
    {
        $this->sale(
            [['sku' => 'PPP-RED', 'total' => '30.000000', 'product_id' => self::TABLE]],
            ['order_placed_at' => self::DAY . ' 12:00:00+00'],
        );
        $this->sale([['sku' => 'PPP-RED', 'total' => '20.000000', 'product_id' => self::CHAIR]]);
        $this->adSpend('ppp-red', '4.000000');

        $rows = $this->products('sort_by=net_sales&sort_direction=desc')->json('data');

        self::assertSame([self::TABLE, self::CHAIR], \array_column($rows, 'shopwired_product_id'));
        self::assertSame(['30.00', '20.00'], \array_column($rows, 'net_sales'));
        self::assertSame(['4.00', '0.00'], \array_column($rows, 'ad_spend'));
        self::assertSame([self::TABLE], \array_column($this->skus()->json('data'), 'shopwired_product_id'));
    }

    #[Test]
    public function an_unsold_product_with_spend_has_a_row_at_minus_its_spend_with_no_skus_sold(): void
    {
        $unsold = $this->product('PPP-UNSOLD', 'Unsold product');
        $this->adSpend('ppp-unsold', '4.500000');

        $rows = $this->products()->json('data');

        self::assertCount(1, $rows);
        self::assertSame([$unsold, 'Unsold product', 0, 0, '-4.50', null], [
            $rows[0]['shopwired_product_id'], $rows[0]['title'], $rows[0]['sku_count'],
            $rows[0]['orders'], $rows[0]['profit'], $rows[0]['margin_pct'],
        ]);
        self::assertSame($unsold, $this->skus()->json('data.0.shopwired_product_id'));
    }

    #[Test]
    public function each_sku_row_carries_the_product_id_of_its_sale_lines(): void
    {
        $this->sale([
            ['sku' => 'PPP-A', 'product_id' => self::CHAIR],
            ['sku' => 'PPP-B', 'product_id' => self::TABLE],
            ['sku' => 'PPP-C', 'product_id' => self::CHAIR],
        ]);

        self::assertSame(
            ['PPP-A' => self::CHAIR, 'PPP-B' => self::TABLE, 'PPP-C' => self::CHAIR],
            \array_column($this->skus()->json('data'), 'shopwired_product_id', 'sku'),
        );
    }

    /** @return iterable<string, array{string, list<int>}> */
    public static function sorts(): iterable
    {
        yield 'default' => ['', [self::TABLE, self::CHAIR, self::LAMP]];
        yield 'profit desc' => ['sort_by=profit&sort_direction=desc', [self::TABLE, self::CHAIR, self::LAMP]];
        yield 'profit asc' => ['sort_by=profit&sort_direction=asc', [self::LAMP, self::CHAIR, self::TABLE]];
        yield 'net_sales desc' => ['sort_by=net_sales&sort_direction=desc', [self::LAMP, self::TABLE, self::CHAIR]];
        yield 'units desc' => ['sort_by=units&sort_direction=desc', [self::CHAIR, self::LAMP, self::TABLE]];
        yield 'margin_pct desc' => ['sort_by=margin_pct&sort_direction=desc', [self::CHAIR, self::TABLE, self::LAMP]];
    }

    /**
     * @param list<int> $expected
     */
    #[Test]
    #[DataProvider('sorts')]
    public function rows_come_back_in_the_requested_order(string $query, array $expected): void
    {
        $this->saleOfThreeProducts();

        self::assertSame($expected, \array_column($this->products($query)->json('data'), 'shopwired_product_id'));
    }

    #[Test]
    public function sorts_products_by_sku_count(): void
    {
        $this->saleOfThreeProducts();

        $descending = $this->products('sort_by=sku_count&sort_direction=desc')->json('data');
        $ascending = $this->products('sort_by=sku_count&sort_direction=asc')->json('data');

        self::assertSame([3, 2, 1], \array_column($descending, 'sku_count'));
        self::assertSame([self::LAMP, self::CHAIR, self::TABLE], \array_column($descending, 'shopwired_product_id'));
        self::assertSame([1, 2, 3], \array_column($ascending, 'sku_count'));
    }

    #[Test]
    public function pages_hold_their_own_products_and_count_them_all(): void
    {
        $this->saleOfThreeProducts();

        $second = $this->products('per_page=2&page=2');

        self::assertSame([self::LAMP], \array_column($second->json('data'), 'shopwired_product_id'));
        $second->assertJsonPath('meta.total', 3)->assertJsonPath('meta.last_page', 2);
    }

    #[Test]
    public function each_report_refuses_a_sort_only_the_other_has(): void
    {
        $this->asRole('admin')->getJson($this->url(self::PRODUCT_URL, 'sort_by=sku'))->assertStatus(422);
        $this->asRole('admin')->getJson($this->url(self::SKU_URL, 'sort_by=sku_count'))->assertStatus(422);
    }

    #[Test]
    public function a_manager_is_forbidden(): void
    {
        $this->asRole('manager')->getJson($this->url(self::PRODUCT_URL))->assertForbidden();
    }

    /** Profits 25, 40 and 5; SKU counts 2, 1 and 3 for the chair, table and lamp. */
    private function saleOfThreeProducts(): void
    {
        $this->sale([
            ['sku' => 'PPP-C1', 'total' => '15.000000', 'quantity' => 5, 'product_id' => self::CHAIR],
            ['sku' => 'PPP-C2', 'total' => '10.000000', 'quantity' => 4, 'product_id' => self::CHAIR],
            ['sku' => 'PPP-T1', 'total' => '80.000000', 'product_id' => self::TABLE],
            ['sku' => 'PPP-L1', 'total' => '95.000000', 'product_id' => self::LAMP],
            ['sku' => 'PPP-L2', 'total' => '5.000000', 'product_id' => self::LAMP],
            ['sku' => 'PPP-L3', 'total' => '5.000000', 'product_id' => self::LAMP],
        ]);
        $this->supplierCost('PPP-T1', '40.0000');
        $this->supplierCost('PPP-L1', '100.0000');
    }

    /**
     * @param list<array{sku: string, total?: string, quantity?: int, title?: string, product_id?: int}> $lines
     * @param array<string, string|null> $overrides shopwired.orders columns
     */
    private function sale(array $lines, array $overrides = []): void
    {
        $this->order($lines, ['order_placed_at' => self::DAY . ' 10:00:00+00', ...$overrides]);
    }

    private function adSpend(string $productItemId, string $cost): void
    {
        DB::table('marketing.ad_product_daily_spend')->insert([
            'platform' => 'google',
            'date' => self::DAY,
            'campaign_id' => 501,
            'product_item_id' => $productItemId,
            'cost' => $cost,
            'clicks' => 1,
            'impressions' => 10,
        ]);
    }

    /**
     * @return TestResponse<JsonResponse>
     */
    private function products(string $query = ''): TestResponse
    {
        return $this->asRole('admin')->getJson($this->url(self::PRODUCT_URL, $query))->assertOk();
    }

    /**
     * @return TestResponse<JsonResponse>
     */
    private function skus(string $query = ''): TestResponse
    {
        return $this->asRole('admin')->getJson($this->url(self::SKU_URL, $query))->assertOk();
    }

    private function url(string $path, string $query = ''): string
    {
        return $path . '?from=' . self::DAY . '&to=' . self::DAY . ($query === '' ? '' : '&' . $query);
    }
}

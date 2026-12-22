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
use Tests\Feature\Concerns\SendsRoleTokens;
use Tests\TestCase;

#[CoversNothing]
final class ProductProfitReportAdSpendTest extends TestCase
{
    use DatabaseTransactions;
    use SeedsProductProfitOrders;
    use SendsRoleTokens;

    private const string URL = '/api/reports/product-profit';

    private const string DAY = '2026-11-01';

    /** A day no seeded order or spend reaches, so an unfiltered report holds only what a test stores. */
    private const string QUIET_DAY = '2031-03-01';

    private int $nextShopwiredExternalId = 2_143_000_000;

    private int $nextCampaignId = 990_000_000;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->fakeSupabaseJwks();
    }

    #[Test]
    public function a_skus_spend_in_the_range_is_its_ad_spend_and_comes_off_its_profit(): void
    {
        $this->order([['sku' => 'PPR-A', 'total' => '30.000000']]);
        $without = $this->report(['PPR-A'])->json('data.0');

        $this->adSpend('PPR-A', '3.000000');
        $this->adSpend('PPR-A', '2.000000', platform: 'bing');
        $this->adSpend('PPR-A', '7.000000', date: '2026-11-02');
        $row = $this->report(['PPR-A'])->json('data.0');

        self::assertSame('0.00', $without['ad_spend']);
        self::assertSame('5.00', $row['ad_spend']);
        self::assertSame('5.00', \bcsub($without['profit'], $row['profit'], 2));
    }

    #[Test]
    public function spend_stored_under_a_lowercased_product_id_matches_its_mixed_case_sku(): void
    {
        $this->order([['sku' => 'PPR-Mixed', 'total' => '30.000000']]);
        $this->adSpend('ppr-mixed', '4.000000');

        $row = $this->report(['PPR-Mixed'])->json('data.0');

        self::assertSame('PPR-Mixed', $row['sku']);
        self::assertSame('4.00', $row['ad_spend']);
        self::assertSame('26.00', $row['profit']);
    }

    #[Test]
    public function a_sku_with_spend_and_no_sales_gets_a_row_at_minus_its_spend(): void
    {
        $this->product('PPR-UNSOLD', 'Unsold product');
        $this->adSpend('ppr-unsold', '4.500000');

        $rows = $this->report(['PPR-UNSOLD'])->json('data');

        self::assertCount(1, $rows);
        self::assertSame('PPR-UNSOLD', $rows[0]['sku']);
        self::assertSame('Unsold product', $rows[0]['title']);
        self::assertSame(0, $rows[0]['orders']);
        self::assertSame(0, $rows[0]['units']);
        self::assertSame('0.00', $rows[0]['net_sales']);
        self::assertSame('4.50', $rows[0]['ad_spend']);
        self::assertSame('-4.50', $rows[0]['profit']);
        self::assertNull($rows[0]['margin_pct']);
    }

    #[Test]
    public function a_sku_with_only_zero_cost_spend_and_no_sales_gets_no_row(): void
    {
        $this->order([['sku' => 'PPR-A']]);
        $this->product('PPR-SEEN', 'Seen product');
        $this->adSpend('ppr-seen', '0.000000');
        $this->adSpend('ppr-seen', '0.000000', platform: 'bing');

        $response = $this->report(['PPR-A', 'PPR-SEEN']);

        self::assertSame(['PPR-A'], \array_column($response->json('data'), 'sku'));
        self::assertSame(1, $response->json('meta.total'));
    }

    #[Test]
    public function the_report_level_figures_are_under_row_totals_with_no_totals_key(): void
    {
        $this->order([['sku' => 'PPR-A']]);

        $body = $this->report(['PPR-A'])->json();

        self::assertArrayHasKey('row_totals', $body);
        self::assertArrayNotHasKey('totals', $body);
        self::assertSame('10.00', $body['row_totals']['net_sales']);
    }

    #[Test]
    public function the_row_totals_ad_spend_is_the_sum_of_the_rows_ad_spend(): void
    {
        $this->order([['sku' => 'PPR-A'], ['sku' => 'PPR-B']]);
        $this->adSpend('PPR-A', '1.255000');
        $this->adSpend('PPR-B', '2.005000');

        $response = $this->report(['PPR-A', 'PPR-B'], 'sort_by=sku&sort_direction=asc');

        self::assertSame(['1.26', '2.01'], \array_column($response->json('data'), 'ad_spend'));
        self::assertSame('3.27', $response->json('row_totals.ad_spend'));
        self::assertSame('16.73', $response->json('row_totals.profit'));
    }

    #[Test]
    public function spend_matching_no_sku_is_unattributed_and_kept_out_of_the_row_totals(): void
    {
        $this->order([['sku' => 'PPR-A']], ['order_placed_at' => self::QUIET_DAY . ' 10:00:00+00']);
        $without = $this->quietDayReport();

        $this->adSpend('ppr-no-such-sku', '3.000000', date: self::QUIET_DAY);
        $with = $this->quietDayReport();

        self::assertSame('3.00', \bcsub($with->json('unattributed_ad_spend'), $without->json('unattributed_ad_spend'), 2));
        self::assertSame($without->json('row_totals'), $with->json('row_totals'));
    }

    #[Test]
    public function a_sku_filter_leaves_the_unattributed_spend_null(): void
    {
        $this->order([['sku' => 'PPR-A']]);
        $this->adSpend('ppr-no-such-sku', '3.000000');

        $body = $this->report(['PPR-A'])->json();

        self::assertArrayHasKey('unattributed_ad_spend', $body);
        self::assertNull($body['unattributed_ad_spend']);
    }

    #[Test]
    public function ad_spend_limited_to_requested_campaigns(): void
    {
        $this->order([['sku' => 'PPR-A', 'total' => '30.000000']]);
        $this->adSpend('PPR-A', '3.000000', campaignId: 501);
        $this->adSpend('PPR-A', '7.000000', campaignId: 502);

        $response = $this->report(['PPR-A'], 'ad_campaign_ids[]=501');

        self::assertSame('3.00', $response->json('data.0.ad_spend'));
        self::assertSame('27.00', $response->json('data.0.profit'));
        self::assertSame('3.00', $response->json('row_totals.ad_spend'));
    }

    #[Test]
    public function ad_spend_limited_to_requested_platforms(): void
    {
        $this->order([['sku' => 'PPR-A', 'total' => '30.000000']]);
        $this->adSpend('PPR-A', '3.000000', platform: 'google');
        $this->adSpend('PPR-A', '7.000000', platform: 'bing');

        self::assertSame('7.00', $this->report(['PPR-A'], 'ad_platforms[]=bing')->json('data.0.ad_spend'));
        self::assertSame('10.00', $this->report(['PPR-A'], 'ad_platforms[]=bing&ad_platforms[]=google')->json('data.0.ad_spend'));
    }

    /** @return iterable<string, array{string, string}> */
    public static function refusedAdFilters(): iterable
    {
        yield 'unknown platform' => ['ad_platforms[]=facebook', 'ad_platforms.0'];
        yield 'campaign id that is not a number' => ['ad_campaign_ids[]=pmax', 'ad_campaign_ids.0'];
    }

    #[Test]
    #[DataProvider('refusedAdFilters')]
    public function an_ad_filter_no_spend_can_match_is_refused(string $query, string $field): void
    {
        $this->asRole('admin')
            ->getJson(self::URL . '?from=' . self::DAY . '&to=' . self::DAY . '&' . $query)
            ->assertStatus(422)
            ->assertJsonValidationErrors([$field], 'error.errors');
    }

    #[Test]
    public function renamed_sku_sales_and_spend_count_towards_live_sku(): void
    {
        $this->product('PPR-NEW', 'Renamed product');
        $this->skuChange('PPR-OLD', 'PPR-NEW');
        $this->order([['sku' => 'PPR-OLD', 'total' => '30.000000']]);
        $this->order([['sku' => 'PPR-NEW', 'total' => '20.000000']]);
        $this->adSpend('ppr-old', '4.000000');
        $this->adSpend('ppr-new', '1.000000');

        $rows = $this->report(['PPR-NEW'])->json('data');

        self::assertCount(1, $rows);
        self::assertSame(['PPR-NEW', 2, '50.00', '5.00', '45.00'], [
            $rows[0]['sku'], $rows[0]['orders'], $rows[0]['net_sales'], $rows[0]['ad_spend'], $rows[0]['profit'],
        ]);
        self::assertSame($rows, $this->report(['PPR-OLD'])->json('data'));
    }

    #[Test]
    public function spend_goes_to_a_live_sku_over_an_old_one_that_differs_only_in_case(): void
    {
        $this->product('PPR-CASE', 'Live product');
        $this->product('PPR-CASE-NEW', 'Renamed product');
        $this->skuChange('ppr-case', 'PPR-CASE-NEW');
        $this->adSpend('ppr-case', '4.000000');

        self::assertSame(['PPR-CASE'], \array_column($this->report(['PPR-CASE', 'PPR-CASE-NEW'])->json('data'), 'sku'));
    }

    private function skuChange(string $oldSku, string $newSku): void
    {
        DB::table('operations.sku_changes')->insert([
            'old_sku' => $oldSku,
            'new_sku' => $newSku,
            'reason' => 'other',
            'created_at' => '2026-11-01 10:00:00+00',
            'completed_at' => '2026-11-01 10:00:00+00',
        ]);
    }

    private function adSpend(string $productItemId, string $cost, string $date = self::DAY, string $platform = 'google', ?int $campaignId = null): void
    {
        DB::table('marketing.ad_product_daily_spend')->insert([
            'platform' => $platform,
            'date' => $date,
            'campaign_id' => $campaignId ?? $this->nextCampaignId++,
            'product_item_id' => $productItemId,
            'cost' => $cost,
            'clicks' => 1,
            'impressions' => 10,
        ]);
    }

    private function product(string $sku, string $title): void
    {
        $externalId = $this->nextShopwiredExternalId++;

        DB::table('shopwired.products')->insert([
            'id' => \sprintf('%08x-0000-4000-8000-%012x', $externalId, 0),
            'external_id' => $externalId,
            'sku' => $sku,
            'title' => $title,
            'description' => '<p>Product</p>',
            'slug' => 'ppr-' . $externalId,
            'url' => '/ppr-' . $externalId,
            'price' => '10.00',
            'stock' => 5,
            'is_active' => true,
            'vat_exclusive' => false,
            'category_ids' => '[]',
            'images' => '[]',
            'custom_fields' => '{}',
            'filters' => '{}',
            'shopwired_created_at' => '2026-11-01 10:00:00+00',
            'shopwired_updated_at' => '2026-11-01 10:00:00+00',
            'created_at' => '2026-11-01 10:00:00+00',
            'updated_at' => '2026-11-01 10:00:00+00',
        ]);
    }

    /**
     * @return TestResponse<JsonResponse>
     */
    private function quietDayReport(): TestResponse
    {
        return $this->asRole('admin')
            ->getJson(self::URL . '?from=' . self::QUIET_DAY . '&to=' . self::QUIET_DAY)
            ->assertOk();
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
            ->getJson(self::URL . '?from=' . self::DAY . '&to=' . self::DAY . '&' . $skuQuery . ($query === '' ? '' : '&' . $query))
            ->assertOk();
    }
}

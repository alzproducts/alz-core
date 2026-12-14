<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Catalog\Repositories;

use App\Application\Catalog\AdsExclude\AdsExcludeRuleParams;
use App\Application\Catalog\Enums\CreditTier;
use App\Infrastructure\Catalog\Repositories\AdsExcludeLabelQueryRepository;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Concerns\SeedsProductProfitOrders;
use Tests\TestCase;

#[CoversClass(AdsExcludeLabelQueryRepository::class)]
final class AdsExcludeLabelQueryRepositoryTest extends TestCase
{
    use DatabaseTransactions;
    use SeedsProductProfitOrders;

    private const int PMAX_CAMPAIGN_ID = 17595493561;

    private const int SKIPPED_CATEGORY_ID = 64912;

    private const string TODAY = '2026-12-01';

    private const string PLACED = '2026-11-01 10:00:00+00';

    private const string FIXED_TIME = '2026-10-01 09:30:00+00';

    private int $nextShopwiredExternalId = 2_144_000_000;

    private int $nextProductExternalId = 2_145_000_000;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(AdsExcludeRuleParams::class, new AdsExcludeRuleParams(
            pmaxCampaignId: self::PMAX_CAMPAIGN_ID,
            windowMonths: 12,
            recentMonths: 3,
            minPmaxSpend: '20.00',
            skippedCategoryId: self::SKIPPED_CATEGORY_ID,
        ));
    }

    #[Test]
    public function a_product_whose_pmax_spend_is_at_least_its_web_gross_profit_is_tagged(): void
    {
        $product = $this->product('AEX-LOSS');
        $this->webSale('AEX-LOSS', total: '30.000000', cost: '10.0000');
        $this->pmaxSpend('AEX-LOSS', '25.000000');

        self::assertSame([$product => true], $this->changes([$product]));
    }

    #[Test]
    public function web_sales_and_pmax_spend_under_a_renamed_sku_count_toward_the_product_that_now_holds_it(): void
    {
        $loss = $this->product('AEX-REN-LOSS');
        $this->skuChange('AEX-REN-LOSS-OLD', 'AEX-REN-LOSS');
        $this->webSale('AEX-REN-LOSS-OLD', total: '30.000000', cost: '10.0000');
        $this->pmaxSpend('AEX-REN-LOSS-OLD', '25.000000');
        $win = $this->product('AEX-REN-WIN');
        $this->skuChange('AEX-REN-WIN-OLD', 'AEX-REN-WIN');
        $this->webSale('AEX-REN-WIN-OLD', total: '80.000000', cost: '10.0000');
        $this->pmaxSpend('AEX-REN-WIN-OLD', '25.000000');

        self::assertSame([$loss => true], $this->changes([$loss, $win]));
    }

    #[Test]
    public function a_live_sku_beats_an_old_sku_that_differs_from_it_only_in_case(): void
    {
        $live = $this->product('AEX-CASE');
        $renamed = $this->product('AEX-CASE-NEW');
        $this->skuChange('aex-case', 'AEX-CASE-NEW');
        $this->webSale('AEX-CASE', total: '80.000000', cost: '10.0000');
        $this->pmaxSpend('AEX-CASE', '25.000000');
        $this->pmaxSpend('AEX-CASE-NEW', '25.000000');

        self::assertSame([$renamed => true], $this->changes([$live, $renamed]));
    }

    #[Test]
    public function sales_and_spend_under_an_exact_old_sku_both_count_toward_its_renamed_product(): void
    {
        $live = $this->product('AEX-EXACT');
        $renamed = $this->product('AEX-EXACT-NEW');
        $this->skuChange('aex-exact', 'AEX-EXACT-NEW');
        $this->webSale('aex-exact', total: '30.000000', cost: '10.0000');
        $this->pmaxSpend('aex-exact', '25.000000');

        self::assertSame([$renamed => true], $this->changes([$live, $renamed]));
    }

    #[Test]
    public function a_product_whose_web_gross_profit_beats_its_spend_is_not_tagged(): void
    {
        $product = $this->product('AEX-WIN');
        $this->webSale('AEX-WIN', total: '80.000000', cost: '10.0000');
        $this->pmaxSpend('AEX-WIN', '25.000000');

        self::assertSame([], $this->changes([$product]));
    }

    #[Test]
    public function spend_below_the_minimum_or_outside_pmax_never_tags(): void
    {
        $small = $this->product('AEX-SMALL');
        $this->pmaxSpend('AEX-SMALL', '19.990000');
        $otherCampaign = $this->product('AEX-OTHER');
        $this->spend('AEX-OTHER', '50.000000', campaignId: 123, platform: 'google');
        $bing = $this->product('AEX-BING');
        $this->spend('AEX-BING', '50.000000', campaignId: self::PMAX_CAMPAIGN_ID, platform: 'bing');

        self::assertSame([], $this->changes([$small, $otherCampaign, $bing]));
    }

    #[Test]
    public function any_account_sale_in_the_window_keeps_a_loss_maker_untagged(): void
    {
        $product = $this->product('AEX-ACCT');
        $this->pmaxSpend('AEX-ACCT', '25.000000');
        $this->order([['sku' => 'AEX-ACCT', 'total' => '1.000000']], ['payment_method_raw' => 'Admin Order', 'order_placed_at' => '2026-01-05 10:00:00+00']);
        $this->supplierCost('AEX-ACCT', '0.5000');

        self::assertSame([], $this->changes([$product]));
    }

    #[Test]
    public function a_product_in_the_skipped_category_is_never_tagged(): void
    {
        $signage = $this->product('AEX-SIGN', categoryIds: [123, self::SKIPPED_CATEGORY_ID]);
        $this->pmaxSpend('AEX-SIGN', '25.000000');
        $other = $this->product('AEX-NOSIGN', categoryIds: [123]);
        $this->pmaxSpend('AEX-NOSIGN', '25.000000');

        self::assertSame([$other => true], $this->changes([$signage, $other]));
    }

    #[Test]
    public function a_product_with_no_recent_pmax_spend_is_never_tagged(): void
    {
        $product = $this->product('AEX-OLD');
        $this->pmaxSpend('AEX-OLD', '60.000000', date: '2026-03-01');

        self::assertSame([], $this->changes([$product]));
    }

    #[Test]
    public function a_credit_tier_1_or_2_product_is_never_tagged(): void
    {
        $tier1 = $this->product('AEX-TIER1');
        $this->pmaxSpend('AEX-TIER1', '25.000000');
        $tier2 = $this->product('AEX-TIER2');
        $this->pmaxSpend('AEX-TIER2', '25.000000');
        $tier3 = $this->product('AEX-TIER3');
        $this->pmaxSpend('AEX-TIER3', '25.000000');
        $this->creditTier($tier1, CreditTier::Tier1);
        $this->creditTier($tier2, CreditTier::Tier2);
        $this->creditTier($tier3, CreditTier::Tier3);

        self::assertSame([$tier3 => true], $this->changes([$tier1, $tier2, $tier3]));
    }

    #[Test]
    public function a_web_line_missing_its_cost_price_keeps_the_product_untagged(): void
    {
        $product = $this->product('AEX-NOCOST');
        $this->order([['sku' => 'AEX-NOCOST', 'total' => '30.000000']], ['order_placed_at' => self::PLACED]);
        $this->pmaxSpend('AEX-NOCOST', '50.000000');

        self::assertSame([], $this->changes([$product]));
    }

    #[Test]
    public function a_published_credit_tier_1_or_2_label_protects_a_product_the_ranking_no_longer_tiers(): void
    {
        $tier1 = $this->product('AEX-LBL1', ['custom_label_0' => CreditTier::Tier1->value]);
        $this->pmaxSpend('AEX-LBL1', '25.000000');
        $tier2 = $this->product('AEX-LBL2', ['custom_label_0' => CreditTier::Tier2->value]);
        $this->pmaxSpend('AEX-LBL2', '25.000000');
        $tier3 = $this->product('AEX-LBL3', ['custom_label_0' => CreditTier::Tier3->value]);
        $this->pmaxSpend('AEX-LBL3', '25.000000');

        self::assertSame([$tier3 => true], $this->changes([$tier1, $tier2, $tier3]));
    }

    #[Test]
    public function spend_on_a_sku_shared_by_two_products_counts_for_neither(): void
    {
        $first = $this->product('AEX-SHARED');
        $second = $this->product('AEX-OWNER');
        $this->variation($second, 'aex-shared');
        $this->pmaxSpend('AEX-SHARED', '25.000000');

        self::assertSame([], $this->changes([$first, $second]));
    }

    #[Test]
    public function a_product_profitable_in_the_last_three_months_is_not_tagged_after_an_earlier_loss(): void
    {
        $product = $this->product('AEX-SEASON');
        $this->pmaxSpend('AEX-SEASON', '60.000000', date: '2026-03-01');
        $this->pmaxSpend('AEX-SEASON', '5.000000');
        $this->webSale('AEX-SEASON', total: '30.000000', cost: '10.0000');

        self::assertSame([], $this->changes([$product]));
    }

    #[Test]
    public function variations_are_judged_with_their_parent_product(): void
    {
        $popular = $this->product('AEX-POP');
        $this->variation($popular, 'AEX-POP-WEAK');
        $this->pmaxSpend('AEX-POP-WEAK', '25.000000');
        $this->webSale('AEX-POP', total: '100.000000', cost: '10.0000');

        $weak = $this->product('AEX-WEAK');
        $this->variation($weak, 'AEX-WEAK-A');
        $this->variation($weak, 'AEX-WEAK-B');
        $this->pmaxSpend('aex-weak-a', '12.000000');
        $this->pmaxSpend('AEX-WEAK-B', '12.000000');

        self::assertSame([$weak => true], $this->changes([$popular, $weak]));
    }

    #[Test]
    public function a_tagged_product_that_stops_meeting_the_rule_is_released_and_other_label_values_are_cleared(): void
    {
        $recovered = $this->product('AEX-BACK', ['custom_label_3' => AdsExcludeRuleParams::LABEL]);
        $legacy = $this->product('AEX-LEGACY', ['custom_label_3' => 'High Converters']);
        $stillLosing = $this->product('AEX-STILL', ['custom_label_3' => AdsExcludeRuleParams::LABEL]);
        $this->pmaxSpend('AEX-STILL', '25.000000');

        self::assertSame([$recovered => false, $legacy => false], $this->changes([$recovered, $legacy, $stillLosing]));
    }

    #[Test]
    public function overrides_beat_the_rule_for_the_whole_product_and_never_exclude_beats_force_exclude(): void
    {
        $kept = $this->product('AEX-KEPT');
        $this->variation($kept, 'AEX-KEPT-V');
        $this->pmaxSpend('AEX-KEPT', '25.000000');
        $this->override('aex-kept-v', 'never_exclude');

        $forced = $this->product('AEX-FORCED');
        $this->variation($forced, 'AEX-FORCED-V');
        $this->override('AEX-FORCED-V', 'force_exclude');

        $both = $this->product('AEX-BOTH', ['custom_label_3' => AdsExcludeRuleParams::LABEL]);
        $this->override('AEX-BOTH', 'force_exclude');
        $this->variation($both, 'AEX-BOTH-V');
        $this->override('AEX-BOTH-V', 'never_exclude');

        self::assertSame([$forced => true, $both => false], $this->changes([$kept, $forced, $both]));
    }

    #[Test]
    public function the_migration_seeds_the_approved_overrides(): void
    {
        $seeded = DB::table('catalog.ads_exclusion_overrides')
            ->orderBy('sku')
            ->pluck('mode', 'sku')
            ->all();

        $expected = [
            '1005210' => 'force_exclude',
            '1005585' => 'never_exclude',
            '1005755' => 'force_exclude',
            'LI-DECBOOK' => 'force_exclude',
        ];
        \ksort($seeded, \SORT_STRING);

        self::assertSame($expected, $seeded);
    }

    /**
     * @param list<int> $productIds
     *
     * @return array<int, bool> exclude by product id, for the given products only
     */
    private function changes(array $productIds): array
    {
        $changes = [];
        foreach ($this->app->make(AdsExcludeLabelQueryRepository::class)->findChanges(new DateTimeImmutable(self::TODAY)) as $change) {
            if (\in_array($change->productId->value, $productIds, true)) {
                $changes[$change->productId->value] = $change->exclude;
            }
        }

        return $changes;
    }

    private function webSale(string $sku, string $total, string $cost): void
    {
        $this->order([['sku' => $sku, 'total' => $total]], ['order_placed_at' => self::PLACED]);
        $this->supplierCost($sku, $cost);
    }

    private function pmaxSpend(string $productItemId, string $cost, string $date = '2026-11-01'): void
    {
        $this->spend($productItemId, $cost, self::PMAX_CAMPAIGN_ID, 'google', $date);
    }

    private function spend(string $productItemId, string $cost, int $campaignId, string $platform, string $date = '2026-11-01'): void
    {
        DB::table('marketing.ad_product_daily_spend')->insert([
            'platform' => $platform,
            'date' => $date,
            'campaign_id' => $campaignId,
            'product_item_id' => $productItemId,
            'cost' => $cost,
            'clicks' => 1,
            'impressions' => 10,
        ]);
    }

    private function skuChange(string $oldSku, string $newSku): void
    {
        DB::table('operations.sku_changes')->insert([
            'old_sku' => $oldSku,
            'new_sku' => $newSku,
            'reason' => 'other',
            'created_at' => self::FIXED_TIME,
            'completed_at' => self::FIXED_TIME,
        ]);
    }

    private function override(string $sku, string $mode): void
    {
        DB::table('catalog.ads_exclusion_overrides')->insert([
            'sku' => $sku,
            'mode' => $mode,
            'reason' => 'test',
            'added_by' => 'test',
        ]);
    }

    /**
     * @param array<string, string> $customFields
     * @param list<int> $categoryIds
     */
    private function product(string $sku, array $customFields = [], array $categoryIds = []): int
    {
        $externalId = $this->nextProductExternalId++;

        DB::table('shopwired.products')->insert([
            'id' => self::productUuid($externalId),
            'external_id' => $externalId,
            'sku' => $sku,
            'title' => "Ads exclude {$sku}",
            'description' => '<p>Ads exclude</p>',
            'slug' => "aex-{$externalId}",
            'url' => "/aex-{$externalId}",
            'price' => '10.00',
            'stock' => 5,
            'is_active' => true,
            'vat_exclusive' => false,
            'category_ids' => \json_encode($categoryIds, \JSON_THROW_ON_ERROR),
            'images' => '[]',
            'custom_fields' => \json_encode((object) $customFields, \JSON_THROW_ON_ERROR),
            'filters' => '{}',
            'shopwired_created_at' => self::FIXED_TIME,
            'shopwired_updated_at' => self::FIXED_TIME,
            'created_at' => self::FIXED_TIME,
            'updated_at' => self::FIXED_TIME,
        ]);

        return $externalId;
    }

    private function variation(int $productExternalId, string $sku): void
    {
        DB::table('shopwired.product_variations')->insert([
            'product_id' => self::productUuid($productExternalId),
            'product_external_id' => $productExternalId,
            'external_id' => $this->nextProductExternalId++,
            'sku' => $sku,
            'stock' => 5,
            'options' => '[]',
            'created_at' => self::FIXED_TIME,
            'updated_at' => self::FIXED_TIME,
        ]);
    }

    private function creditTier(int $productExternalId, CreditTier $tier): void
    {
        DB::table('catalog.credit_product_popularity_snapshots')->insert([
            'snapshot_date' => '2099-12-31',
            'algorithm_version' => 1,
            'parent_external_id' => $productExternalId,
            'calculated_sort_order' => 1,
            'main_qty' => 0,
            'main_turnover' => 0,
            'recent_qty' => 0,
            'recent_turnover' => 0,
            'main_qty_rank' => 0,
            'main_turnover_rank' => 0,
            'recent_qty_rank' => 0,
            'recent_turnover_rank' => 0,
            'main_score' => 0,
            'recent_score' => 0,
            'final_score' => 1,
            'trend' => 0,
            'credit_tier' => $tier->value,
        ]);
    }

    private static function productUuid(int $externalId): string
    {
        return \sprintf('%08x-0000-4000-8000-%012x', $externalId, 0);
    }
}

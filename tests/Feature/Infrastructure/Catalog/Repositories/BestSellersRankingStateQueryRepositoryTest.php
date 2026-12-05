<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Catalog\Repositories;

use App\Infrastructure\Catalog\Repositories\BestSellersRankingStateQueryRepository;
use Illuminate\Support\Facades\DB;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(BestSellersRankingStateQueryRepository::class)]
final class BestSellersRankingStateQueryRepositoryTest extends TestCase
{
    private const int MAIN_SELLER = 2147483100;

    private const int RECENT_SELLER = 2147483101;

    private const int NON_SELLER = 2147483102;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        DB::setDefaultConnection('pgsql');
        // intentional: no DB trait — under --parallel it swaps to a per-worker database; a plain transaction keeps the fixtures private
        DB::beginTransaction();
    }

    #[Override]
    protected function tearDown(): void
    {
        DB::rollBack();

        parent::tearDown();
    }

    #[Test]
    public function only_products_with_sales_in_either_period_rank_best_sellers_highest_score_first(): void
    {
        $this->snapshot(self::NON_SELLER, mainQty: 0, recentQty: 0, finalScore: '1.00');
        $this->snapshot(self::RECENT_SELLER, mainQty: 0, recentQty: 3, finalScore: '2.00');
        $this->snapshot(self::MAIN_SELLER, mainQty: 7, recentQty: 0, finalScore: '6.50');

        self::assertSame(
            [self::MAIN_SELLER, self::RECENT_SELLER],
            $this->app->make(BestSellersRankingStateQueryRepository::class)->findTopRankedProductIds(10),
        );
    }

    private function snapshot(int $productId, int $mainQty, int $recentQty, string $finalScore): void
    {
        DB::table('catalog.product_popularity_snapshots')->insert([
            'snapshot_date' => '2099-12-31',
            'algorithm_version' => 1,
            'parent_external_id' => $productId,
            'calculated_sort_order' => 1,
            'main_qty' => $mainQty,
            'main_turnover' => 0,
            'recent_qty' => $recentQty,
            'recent_turnover' => 0,
            'main_qty_rank' => 0,
            'main_turnover_rank' => 0,
            'recent_qty_rank' => 0,
            'recent_turnover_rank' => 0,
            'main_score' => 0,
            'recent_score' => 0,
            'final_score' => $finalScore,
            'trend' => 0,
        ]);
    }
}

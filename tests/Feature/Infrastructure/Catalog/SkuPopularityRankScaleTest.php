<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Catalog;

use App\Domain\Catalog\Product\Enums\PopularityBucket;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversNothing]
final class SkuPopularityRankScaleTest extends TestCase
{
    use DatabaseTransactions;

    #[Test]
    public function popularity_bucket_rank_scale_matches_the_active_sku_popularity_config(): void
    {
        $maxRank = DB::table('catalog.sku_popularity_ranking_config')
            ->where('is_active', true)
            ->value('max_rank');

        self::assertSame(PopularityBucket::SKU_POPULARITY_MAX_RANK, $maxRank);
    }
}

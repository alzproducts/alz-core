<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Catalog;

use Database\Seeders\ProductSlice\Builders\PopularityBuilder;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(PopularityBuilder::class)]
final class PopularitySeedConfigContractTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function rankingConfigTables(): iterable
    {
        yield 'product' => ['catalog.product_popularity_ranking_config'];
        yield 'sku' => ['catalog.sku_popularity_ranking_config'];
    }

    #[Test]
    #[DataProvider('rankingConfigTables')]
    public function seeded_snapshots_match_the_migration_seeded_active_config(string $table): void
    {
        $active = DB::table($table)->where('is_active', true)->sole(['algorithm_version', 'max_rank']);

        self::assertSame(
            [PopularityBuilder::ALGORITHM_VERSION, PopularityBuilder::MAX_RANK],
            [(int) $active->algorithm_version, (int) $active->max_rank],
        );
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Database;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversNothing]
final class AdProductDailySpendCampaignDateIndexMigrationTest extends TestCase
{
    use DatabaseTransactions;

    private const string MIGRATION = 'database/migrations/2026_12_20_100001_add_marketing_ad_product_daily_spend_campaign_date_index.php';

    private const string INDEX = 'ad_product_daily_spend_platform_campaign_date_idx';

    private const string HAND_BUILT = 'spend_platform_campaign_date_by_hand';

    #[Test]
    public function spend_index_migration_tolerates_existing_index(): void
    {
        DB::statement('DROP INDEX marketing.' . self::INDEX);
        DB::statement('CREATE INDEX ' . self::HAND_BUILT . ' ON marketing.ad_product_daily_spend (platform, campaign_id, date)');

        $this->migration()->up();
        $this->migration()->up();

        self::assertSame([self::HAND_BUILT], $this->campaignDateIndexes());
    }

    #[Test]
    public function it_creates_the_index_when_none_covers_the_columns(): void
    {
        DB::statement('DROP INDEX marketing.' . self::INDEX);
        DB::statement('CREATE INDEX spend_platform_campaign_only ON marketing.ad_product_daily_spend (platform, campaign_id)');

        $this->migration()->up();

        self::assertSame([self::INDEX], $this->campaignDateIndexes());
    }

    #[Test]
    public function the_index_serves_a_campaign_date_range_read(): void
    {
        DB::statement('SET LOCAL enable_seqscan = off');

        $plan = DB::selectOne(
            "EXPLAIN (FORMAT JSON) SELECT product_item_id, cost FROM marketing.ad_product_daily_spend
             WHERE platform = 'google' AND campaign_id = 42 AND date >= '2026-01-01' AND date < '2026-02-01'",
        )->{'QUERY PLAN'};

        self::assertStringContainsString('"Index Name": "' . self::INDEX . '"', $plan);
    }

    /** @return list<string> */
    private function campaignDateIndexes(): array
    {
        return \array_column(DB::select(
            "SELECT indexname FROM pg_indexes
             WHERE schemaname = 'marketing' AND tablename = 'ad_product_daily_spend'
                 AND indexdef LIKE '%(platform, campaign_id, date)'
             ORDER BY indexname",
        ), 'indexname');
    }

    private function migration(): Migration
    {
        return require \base_path(self::MIGRATION);
    }
}

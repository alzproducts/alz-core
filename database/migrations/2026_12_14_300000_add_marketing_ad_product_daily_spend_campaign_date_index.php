<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Lets the Ads Exclude decisions read one campaign's spend over a date range without scanning every product's rows:
 * platform and campaign first, then date, with the SKU and cost carried for an index-only scan.
 *
 * @see 2026_12_07_200000_create_marketing_ad_product_daily_spend_table
 */
return new class extends Migration {
    private const string INDEX = 'marketing.ad_product_daily_spend_platform_campaign_date_idx';

    public function up(): void
    {
        // intentional: production may build this index ahead of the deploy, with CREATE INDEX CONCURRENTLY, to time the decisions.
        // A cancelled concurrent build leaves an invalid index under the name, which IF NOT EXISTS would keep, so drop it first.
        $invalid = DB::selectOne(
            'SELECT 1 FROM pg_index WHERE indexrelid = to_regclass(?) AND NOT indisvalid',
            [self::INDEX],
        );
        if ($invalid !== null) {
            DB::statement('DROP INDEX ' . self::INDEX);
        }

        DB::statement(<<<'SQL'
            CREATE INDEX IF NOT EXISTS ad_product_daily_spend_platform_campaign_date_idx
                ON marketing.ad_product_daily_spend (platform, campaign_id, date)
                INCLUDE (product_item_id, cost)
            SQL);
    }

    public function down(): void
    {
        DB::statement('DROP INDEX ' . self::INDEX);
    }
};

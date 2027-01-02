<?php

declare(strict_types=1);

namespace Tests\Unit\Static\Support;

final class MigrationSchemaGuardCheck
{
    // intentional: these migrations have run everywhere; qualifying them risks a fresh database differing from production
    public const array UNQUALIFIED_TABLES = [
        '0001_01_01_000001_create_cache_table.php',
        '0001_01_01_000002_create_jobs_table.php',
        '2026_03_12_004426_create_sync_cursors_table.php',
    ];

    /** @var array<string, list<string>> migrations allowed to add a blocking index or a validated constraint, by reason */
    public const array BLOCKING_CHANGES = [
        'already run in production, and a merged migration is never edited' => [
            '2026_01_14_224430_drop_unique_email_on_shopwired_customers.php',
            '2026_01_28_100000_add_category_to_linnworks_stock_items.php',
            '2026_01_29_044733_drop_unique_reference_shopwired_orders.php',
            '2026_02_01_100000_add_orders_deduplication_index_shopwired.php',
            '2026_02_05_173634_add_filters_to_shopwired_products_table.php',
            '2026_03_04_100000_add_unique_constraint_to_shopwired_order_refunds.php',
            '2026_03_24_110000_add_variation_hash_to_shopwired_order_products.php',
            '2026_03_31_120000_add_category_ids_gin_index_shopwired_products.php',
            '2026_04_16_100000_add_click_id_columns_to_public_ingest_contact_submissions.php',
            '2026_05_23_002841_add_ad_platform_to_customer_service_contact_submission_actions.php',
            '2026_05_26_200000_add_call_sid_and_updated_at_to_customer_service_call_tracking_calls.php',
            '2026_05_27_100001_add_created_at_index_to_customer_service_call_tracking_calls.php',
            '2026_07_05_100000_add_title_search_gin_index_to_catalog_products_view.php',
            '2026_10_31_100100_add_title_search_gin_index_to_shopwired_products.php',
            '2026_11_23_100000_align_adopted_tables_access_config_public.php',
            '2026_11_27_100000_widen_quickbooks_order_sync_errors_trigger_check.php',
            '2026_12_05_100000_add_reference_indexes_to_linnworks_orders_and_order_returns.php',
            '2026_12_07_200000_add_shopwired_orders_external_id_text_index.php',
            '2026_12_20_100001_add_marketing_ad_product_daily_spend_campaign_date_index.php',
            '2026_12_21_200000_add_customer_service_call_tracking_actions_lease_columns.php',
            '2026_12_22_110000_add_catalog_buyer_class_rules_trade_class.php',
            '2026_12_22_300000_add_customer_service_call_tracking_visits_last_seen_at.php',
            '2026_12_22_500000_add_operations_sku_changes_status.php',
            '2026_12_23_110000_add_catalog_product_images_shop_copy_master_version.php',
            '2026_12_23_120000_add_catalog_product_images_live_version.php',
            '2026_12_23_130000_add_catalog_product_images_shop_copy_made_at.php',
            '2026_12_23_170001_add_catalog_product_images_checked_file.php',
        ],
    ];

    public const string TABLE_FIX = 'schema-qualify the table in Schema::create() and Schema::table(), for example \'shopwired.orders\': an unqualified table lands in whichever schema search_path resolves first';

    public const string CREATE_FIX = 'guard CREATE SCHEMA with a pg_namespace check: migrations re-run on make db-reset-full';

    public const string DROP_FIX = 'revoke the schema\'s grants before DROP SCHEMA ... CASCADE in down()';

    public const string REALTIME_FIX = 'never create realtime schema objects: Supabase\'s realtime-migrate owns them, and a missing one must fail the migration';

    public const string INDEX_FIX = 'add the index with CONCURRENTLY, or ->online() on a direct $table->index() call, in a migration of its own that sets $withinTransaction = false: a plain build blocks writes to the table until it finishes. For a small table, list the migration in BLOCKING_CHANGES with that reason';

    public const string CONSTRAINT_FIX = 'add the constraint with NOT VALID, or ->notValid() on a foreign key, and run VALIDATE CONSTRAINT in a later migration: checking every row at once locks the table. For a small table, list the migration in BLOCKING_CHANGES with that reason';

    private const string REALTIME_CREATE = '/\\bCREATE\\s+(?:OR\\s+REPLACE\\s+)?(?:UNLOGGED\\s+|MATERIALIZED\\s+)?(?:SCHEMA|TABLE|VIEW|FUNCTION|PROCEDURE|SEQUENCE|TYPE)\\s+(?:IF\\s+NOT\\s+EXISTS\\s+)?"?realtime"?\\b|Schema::create\\(\\s*([\'"])realtime\\./i';

    /**
     * @param array<string, string> $contents migration contents keyed by repo-relative path
     *
     * @return list<string> offending paths, each with the fix
     */
    public static function violations(array $contents): array
    {
        if ($contents === []) {
            return ['the file listing is empty'];
        }

        $violations = [];

        foreach ($contents as $path => $content) {
            if (self::hasUnqualifiedTable($content) && ! \in_array(\basename($path), self::UNQUALIFIED_TABLES, true)) {
                $violations[] = \sprintf('%s: %s', $path, self::TABLE_FIX);
            }

            if (\preg_match('/\bCREATE\s+SCHEMA\b/i', $content) === 1 && \mb_stripos($content, 'pg_namespace') === false) {
                $violations[] = \sprintf('%s: %s', $path, self::CREATE_FIX);
            }

            if (\preg_match('/\bDROP\s+SCHEMA\b/i', $content) === 1 && \preg_match('/\bREVOKE\b/i', $content) !== 1) {
                $violations[] = \sprintf('%s: %s', $path, self::DROP_FIX);
            }

            if (\preg_match(self::REALTIME_CREATE, $content) === 1) {
                $violations[] = \sprintf('%s: %s', $path, self::REALTIME_FIX);
            }

            \array_push($violations, ...self::blockingChanges($path, $content));
        }

        return $violations;
    }

    /** @return list<string> */
    private static function blockingChanges(string $path, string $content): array
    {
        if (\in_array(\basename($path), \array_merge(...\array_values(self::BLOCKING_CHANGES)), true)) {
            return [];
        }

        $blocking = MigrationSchemaChanges::blocking($content);

        return [
            ...\array_map(static fn(string $table): string => \sprintf('%s: %s: %s', $path, $table, self::INDEX_FIX), $blocking['indexes']),
            ...\array_map(static fn(string $table): string => \sprintf('%s: %s: %s', $path, $table, self::CONSTRAINT_FIX), $blocking['constraints']),
        ];
    }

    private static function hasUnqualifiedTable(string $content): bool
    {
        return \preg_match('/Schema::(?:connection\([^)]*\)->)?(?:create|table)\(\s*([\'"])[^\'".]+\1/', $content) === 1;
    }
}

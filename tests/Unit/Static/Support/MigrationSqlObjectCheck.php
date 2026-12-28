<?php

declare(strict_types=1);

namespace Tests\Unit\Static\Support;

use PhpToken;

final class MigrationSqlObjectCheck
{
    /** The migrations that created a view or query function before each had its own file. Never add one. */
    public const array CREATED_BEFORE_FILES = [
        '2026_02_01_100001_create_orders_deduplicated_view_shopwired.php',
        '2026_03_24_130000_create_shopwired_order_products_resolved_view.php',
        '2026_03_31_110001_create_catalog_product_views.php',
        '2026_03_31_110001_create_catalog_products_with_changed_ratings_view.php',
        '2026_04_03_000001_update_catalog_products_view_stock_from_linnworks.php',
        '2026_04_04_013553_create_catalog_products_with_changed_rating_filters_view.php',
        '2026_04_11_100000_create_catalog_products_with_changed_vat_relief_filters_view.php',
        '2026_04_11_200000_create_catalog_products_with_changed_offers_filters_view.php',
        '2026_04_11_210000_create_catalog_products_with_changed_shipping_offers_filters_view.php',
        '2026_04_11_220000_create_catalog_products_with_changed_shipping_options_filters_view.php',
        '2026_04_12_100001_create_catalog_product_popularity_ranking_view.php',
        '2026_04_12_100003_create_catalog_product_popularity_ranking_latest_view.php',
        '2026_04_16_000001_add_main_category_ids_to_catalog_products_view.php',
        '2026_04_17_000001_create_catalog_orders_view.php',
        '2026_04_17_000002_create_catalog_customers_view.php',
        '2026_04_18_024602_add_available_physical_stock_to_catalog_product_views.php',
        '2026_04_21_041810_add_popularity_to_catalog_products_view.php',
        '2026_04_24_120000_fix_catalog_views_margin_zero_cost.php',
        '2026_05_01_100000_create_catalog_sku_aliases_view.php',
        '2026_05_01_100002_create_catalog_sku_popularity_ranking_view.php',
        '2026_05_01_100004_create_catalog_sku_popularity_ranking_latest_view.php',
        '2026_05_01_100005_add_popularity_to_catalog_product_variations_view.php',
        '2026_05_02_100001_expand_catalog_product_variations_view_with_parent_columns.php',
        '2026_05_06_100001_add_supplier_name_and_stock_value_to_catalog_product_variations_view.php',
        '2026_05_16_100001_add_net_margin_single_unit_to_catalog_product_views.php',
        '2026_05_17_100000_add_margin_min_max_to_catalog_product_views.php',
        '2026_05_17_300000_create_marketing_contact_submission_dashboard_view.php',
        '2026_05_19_100000_add_price_last_updated_at_to_catalog_products_view.php',
        '2026_05_20_072317_add_dismissed_at_and_has_ad_id_to_marketing_contact_submission_dashboard_view.php',
        '2026_05_22_100001_create_catalog_credit_product_popularity_ranking_view.php',
        '2026_05_22_100003_create_catalog_credit_product_popularity_ranking_latest_view.php',
        '2026_05_23_002842_rebuild_marketing_contact_submission_dashboard_view_multi_platform.php',
        '2026_05_27_100000_create_marketing_potential_conversions_view.php',
        '2026_05_29_100001_update_marketing_potential_conversions_view_annotations_and_lead_status.php',
        '2026_06_03_100000_add_cost_price_last_updated_at_to_catalog_products_view.php',
        '2026_06_19_100000_create_checkout_basket_recovery_matches_function.php',
        '2026_06_21_100000_convert_catalog_products_view_to_materialized.php',
        '2026_10_25_100100_update_catalog_products_with_changed_offers_filters_view.php',
        '2026_10_31_100000_replace_catalog_products_view_with_live_view.php',
        '2026_11_21_100000_add_payment_method_raw_to_shopwired_orders.php',
        '2026_11_21_200000_create_quickbooks_order_sync_schema.php',
        '2026_12_03_200000_create_catalog_shopwired_linnworks_related_orders_view.php',
        '2026_12_03_300000_create_linnworks_order_item_costs_view.php',
        '2026_12_03_400000_add_payment_type_and_absorbed_delivery_estimate_to_catalog_orders_view.php',
        '2026_12_03_400000_create_catalog_shopwired_linnworks_order_lines_view.php',
        '2026_12_03_500000_null_zero_quantity_composite_cost_in_linnworks_order_item_costs_view.php',
        '2026_12_03_600000_zero_absorbed_delivery_estimate_for_adhoc_shipping_in_catalog_orders_view.php',
        '2026_12_03_700000_create_catalog_order_line_costs_view.php',
        '2026_12_04_100000_create_catalog_product_profit_lines_view.php',
        '2026_12_05_200000_create_catalog_shopwired_linnworks_related_orders_between_function.php',
        '2026_12_05_300000_create_catalog_order_lines_and_line_costs_between_functions.php',
        '2026_12_05_400000_create_catalog_product_profit_sale_lines_view.php',
        '2026_12_07_100000_make_shopwired_order_products_vat_rate_nullable.php',
        '2026_12_07_200000_create_catalog_product_profit_line_adjustments_between_function.php',
        '2026_12_07_200000_update_catalog_orders_view_treat_ebay_as_checkout.php',
        '2026_12_13_100000_create_catalog_ads_exclude_decisions_function.php',
        '2026_12_13_110000_create_catalog_buyer_class_rules_table.php',
        '2026_12_13_110001_add_catalog_orders_and_customers_views_buyer_class.php',
        '2026_12_18_100000_update_catalog_product_profit_line_adjustments_function.php',
        '2026_12_20_100000_update_catalog_shopwired_linnworks_related_orders_between_function.php',
        '2026_12_21_100000_add_catalog_products_view_displayed_sort_columns.php',
        '2026_12_21_100001_update_catalog_shopwired_linnworks_order_lines_between_functions.php',
        '2026_12_22_100000_create_catalog_product_profit_exceptions_between_function.php',
        '2026_12_22_200000_update_catalog_shopwired_linnworks_order_line_items_between_function.php',
        '2026_12_22_210000_create_catalog_product_profit_report_functions.php',
        '2026_12_22_300000_create_catalog_shopwired_linnworks_despatch_costs_between_function.php',
        '2026_12_22_300001_create_catalog_business_domains_view.php',
        '2026_12_22_300001_update_marketing_potential_conversions_view_last_seen_window.php',
        '2026_12_22_400000_create_catalog_product_list_input_functions.php',
        '2026_12_22_400001_create_catalog_product_enrichment_view.php',
        '2026_12_22_500000_update_catalog_ads_exclude_decisions_function.php',
        '2026_12_22_500000_update_checkout_basket_recovery_matches_function.php',
        '2026_12_22_500001_update_catalog_sku_popularity_ranking_view_product_lines_only.php',
        '2026_12_22_600000_create_catalog_product_profit_report_by_product_function.php',
        '2026_12_22_600000_create_catalog_products_with_changed_availability_filters_view.php',
        '2026_12_23_000000_update_marketing_potential_conversions_view_stage.php',
        '2026_12_23_100001_create_catalog_sku_stock_items_view.php',
        '2026_12_23_100002_update_catalog_shopwired_linnworks_sku_stock_item_match_functions.php',
        '2026_12_23_100003_update_catalog_product_profit_exceptions_between_function.php',
        '2026_12_26_100000_match_checkout_basket_recovery_from_the_order.php',
    ];

    /** Schemas whose views and functions stay in migrations: SqlObjectFolder::SCHEMAS lists the others. */
    private const array MIGRATION_SCHEMAS = ['access', 'public', 'utils'];

    private const string CREATED = '/\bCREATE\s+(?:OR\s+REPLACE\s+)?(VIEW|FUNCTION)\s+([^\s(;\'"]*)(\s*\([^)]*\)\s*RETURNS\s+trigger\b)?/i';

    /**
     * @param array<string, string> $contents migration contents keyed by repo-relative path
     *
     * @return list<string> offending paths, each with the file its SQL belongs in
     */
    public static function violations(array $contents): array
    {
        if ($contents === []) {
            return ['the file listing is empty'];
        }

        $violations = [];

        foreach (\array_diff_key($contents, \array_flip(self::exemptPaths())) as $path => $content) {
            foreach (self::created($content) as $file) {
                $violations[] = \sprintf('%s creates a view or query function: put its SQL in %s, which php artisan migrate applies after the migrations', $path, $file);
            }
        }

        return $violations;
    }

    /** @return list<string> */
    private static function exemptPaths(): array
    {
        return \array_map(static fn(string $name): string => MigrationFileNameCheck::DIRECTORY . '/' . $name, self::CREATED_BEFORE_FILES);
    }

    /** @return list<string> the file each created view or query function belongs in */
    private static function created(string $content): array
    {
        \preg_match_all(self::CREATED, self::withoutComments($content), $matches, PREG_SET_ORDER);
        $files = [];

        foreach ($matches as $match) {
            $staysInMigration = isset($match[3]) || \in_array(\explode('.', $match[2])[0], self::MIGRATION_SCHEMAS, true);

            if (! $staysInMigration) {
                $files[] = \sprintf('database/%ss/%s.sql', \mb_strtolower($match[1]), $match[2]);
            }
        }

        return \array_values(\array_unique($files));
    }

    private static function withoutComments(string $content): string
    {
        $code = \array_filter(PhpToken::tokenize($content), static fn(PhpToken $token): bool => ! $token->is([T_COMMENT, T_DOC_COMMENT]));

        return \implode('', \array_column($code, 'text'));
    }
}

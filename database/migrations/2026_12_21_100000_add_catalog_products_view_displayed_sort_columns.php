<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Appends to catalog.products_view the values GET /api/products displays, for its sorts to order by: price, effective
 * price, available stock and profit margin after ProductViewPricing::aggregate() and Stock::fromParentAndVariants()
 * fall back to the variations. No existing column changes.
 *
 * @see 2026_10_31_100000_replace_catalog_products_view_with_live_view
 */
return new class extends Migration {
    /** UK standard VAT, as a fraction of the net price. */
    private const string STANDARD_VAT_RATE = '0.20';

    /** Displayed money is rounded to the penny before it is compared or used in a margin, as Money does. */
    private const int PENCE_DECIMALS = 2;

    private const int MARGIN_PERCENT_DECIMALS = 2;

    private const string PREVIOUS_VIEW_MIGRATION = '2026_10_31_100000_replace_catalog_products_view_with_live_view.php';

    public function up(): void
    {
        $vatRate = self::STANDARD_VAT_RATE;
        $pence = self::PENCE_DECIMALS;
        $marginDecimals = self::MARGIN_PERCENT_DECIMALS;

        // intentional: the new columns come last, so CREATE OR REPLACE keeps the view's grants and never leaves it missing.
        DB::statement(<<<SQL
            CREATE OR REPLACE VIEW catalog.products_view AS
            WITH RECURSIVE tax_config AS (
                SELECT {$vatRate} AS standard_vat_rate
            ), pricing AS (
                SELECT p.id, p.price, p.sale_price, p.vat_exclusive,
                    (p.sale_price IS NOT NULL AND p.sale_price > 0 AND p.sale_price < p.price) AS is_on_sale,
                    CASE WHEN p.sale_price IS NOT NULL AND p.sale_price > 0 AND p.sale_price < p.price THEN p.sale_price ELSE p.price END AS effective_price,
                    CASE WHEN p.sale_price IS NOT NULL AND p.sale_price > 0 AND p.sale_price < p.price
                         THEN CASE WHEN p.vat_exclusive THEN p.sale_price ELSE p.sale_price / (1 + tc.standard_vat_rate) END
                         ELSE CASE WHEN p.vat_exclusive THEN p.price ELSE p.price / (1 + tc.standard_vat_rate) END
                    END AS effective_price_net
                FROM shopwired.products p CROSS JOIN tax_config tc
            ), main_cats AS (
                SELECT c.external_id FROM shopwired.categories c
                WHERE c.custom_fields @> '{"is_main_category": true}'::jsonb
            ), ancestors(cat_id, ancestor_id) AS (
                SELECT c.external_id, c.external_id FROM shopwired.categories c
                UNION ALL
                SELECT a.cat_id, pid.val::integer
                FROM ancestors a
                JOIN shopwired.categories c ON c.external_id = a.ancestor_id
                CROSS JOIN LATERAL jsonb_array_elements_text(c.parent_ids) pid(val)
            ), cat_main_map AS MATERIALIZED (
                SELECT DISTINCT a.cat_id, a.ancestor_id AS main_cat_id
                FROM ancestors a JOIN main_cats mc ON mc.external_id = a.ancestor_id
            ), product_main_cats AS (
                SELECT p.id AS product_id, jsonb_agg(DISTINCT cmm.main_cat_id ORDER BY cmm.main_cat_id) AS main_category_ids
                FROM shopwired.products p
                CROSS JOIN LATERAL jsonb_array_elements_text(p.category_ids) elem(cat_id)
                JOIN cat_main_map cmm ON cmm.cat_id = elem.cat_id::integer
                GROUP BY p.id
            ), var_rows AS (
                SELECT v.product_id,
                    (COALESCE(v.sale_price, p.sale_price) IS NOT NULL AND COALESCE(v.sale_price, p.sale_price) > 0
                        AND COALESCE(v.sale_price, p.sale_price) < COALESCE(v.price, p.price)) AS is_on_sale,
                    CASE WHEN COALESCE(v.sale_price, p.sale_price) IS NOT NULL AND COALESCE(v.sale_price, p.sale_price) > 0
                              AND COALESCE(v.sale_price, p.sale_price) < COALESCE(v.price, p.price)
                         THEN CASE WHEN p.vat_exclusive THEN COALESCE(v.sale_price, p.sale_price) ELSE COALESCE(v.sale_price, p.sale_price) / (1 + tc.standard_vat_rate) END
                         ELSE CASE WHEN p.vat_exclusive THEN COALESCE(v.price, p.price) ELSE COALESCE(v.price, p.price) / (1 + tc.standard_vat_rate) END
                    END AS eff_net,
                    round(COALESCE(v.price, p.price), {$pence}) AS price,
                    round(CASE WHEN COALESCE(v.sale_price, p.sale_price) > 0 AND COALESCE(v.sale_price, p.sale_price) < COALESCE(v.price, p.price)
                         THEN COALESCE(v.sale_price, p.sale_price) ELSE COALESCE(v.price, p.price) END, {$pence}) AS effective_price,
                    GREATEST(COALESCE(si.available, v.stock, 0), 0) AS available_stock,
                    s.purchase_price, fdsc.cost AS fd_cost
                FROM shopwired.product_variations v
                JOIN shopwired.products p ON p.id = v.product_id
                CROSS JOIN tax_config tc
                LEFT JOIN linnworks.stock_items si ON si.item_number = v.sku AND si.item_number IS NOT NULL AND si.item_number <> ''
                LEFT JOIN linnworks.stock_item_suppliers s ON s.stock_item_id = si.stock_item_id AND s.is_default = true AND s.purchase_price IS NOT NULL
                LEFT JOIN catalog.free_delivery_shipping_costs fdsc ON (p.custom_fields ->> 'free_delivery') = fdsc.delivery_type
            ), vm AS (
                SELECT product_id,
                    min(m) AS var_profit_margin_min, max(m) AS var_profit_margin_max,
                    min(n) AS var_net_margin_min, max(n) AS var_net_margin_max,
                    bool_or(is_on_sale) AS any_variation_on_sale,
                    min(price) AS var_price_min,
                    min(effective_price) AS var_effective_price_min,
                    CASE WHEN min(effective_price) = max(effective_price) THEN min(effective_price) END AS var_common_effective_price,
                    CASE WHEN count(cost) = count(*) AND min(cost) = max(cost) THEN min(cost) END AS var_common_cost,
                    sum(available_stock) AS var_available_stock
                FROM (
                    SELECT product_id, is_on_sale, price, effective_price, available_stock,
                        round(NULLIF(purchase_price, 0), {$pence}) AS cost,
                        CASE WHEN purchase_price > 0 AND eff_net > 0 THEN round((eff_net - purchase_price) / eff_net * 100, 2) END AS m,
                        CASE WHEN purchase_price > 0 AND eff_net > 0 THEN round((eff_net - (purchase_price + COALESCE(fd_cost, 0))) / eff_net * 100, 2) END AS n
                    FROM var_rows
                ) x
                GROUP BY product_id
            ), all_skus AS (
                SELECT p.id AS product_id, p.sku FROM shopwired.products p WHERE p.sku IS NOT NULL
                UNION ALL
                SELECT v.product_id, v.sku FROM shopwired.product_variations v WHERE v.sku IS NOT NULL
            ), price_history AS (
                SELECT a.product_id, max(pp.effective_from) AS latest_price_change
                FROM all_skus a JOIN operations.price_periods pp ON pp.sku = a.sku AND pp.effective_to IS NULL
                GROUP BY a.product_id
            ), cost_price_history AS (
                SELECT a.product_id, max(cpc.changed_at) AS latest_cost_price_change
                FROM all_skus a JOIN catalog.cost_price_changes cpc ON cpc.sku = a.sku
                GROUP BY a.product_id
            ), live_products_view AS (
                SELECT p.id, p.external_id, p.sku, p.gtin, p.title, p.description, p.slug, p.url,
                    p.price, p.sale_price, p.compare_price,
                    COALESCE(si.quantity, p.stock) AS stock,
                    COALESCE(si.available, p.stock, 0) AS available_stock,
                    COALESCE(si.quantity, p.stock, 0) AS physical_stock,
                    p.is_active, p.vat_exclusive, p.vat_relief, p.weight, p.meta_title, p.meta_description,
                    p.category_ids, p.images, p.custom_fields, p.filters, p.sort_order,
                    p.shopwired_created_at, p.shopwired_updated_at, p.created_at, p.updated_at,
                    pr.is_on_sale,
                    pr.is_on_sale OR COALESCE(vm.any_variation_on_sale, false) AS has_any_sale,
                    pr.effective_price,
                    s.purchase_price AS cost_price,
                    CASE WHEN s.purchase_price > 0 AND pr.effective_price_net > 0 THEN round((pr.effective_price_net - s.purchase_price) / pr.effective_price_net * 100, 2) END AS profit_margin,
                    ((p.custom_fields ->> 'free_delivery') IS NOT NULL AND (p.custom_fields ->> 'free_delivery') <> '' AND (p.custom_fields ->> 'free_delivery') <> 'none') AS has_free_delivery,
                    COALESCE(pmc.main_category_ids, '[]'::jsonb) AS main_category_ids,
                    prl.calculated_sort_order AS popularity_rank,
                    ppc.max_rank AS popularity_max,
                    COALESCE(CASE WHEN s.purchase_price > 0 AND pr.effective_price_net > 0 THEN round((pr.effective_price_net - s.purchase_price) / pr.effective_price_net * 100, 2) END, vm.var_profit_margin_min) AS profit_margin_min,
                    COALESCE(CASE WHEN s.purchase_price > 0 AND pr.effective_price_net > 0 THEN round((pr.effective_price_net - s.purchase_price) / pr.effective_price_net * 100, 2) END, vm.var_profit_margin_max) AS profit_margin_max,
                    COALESCE(CASE WHEN s.purchase_price > 0 AND pr.effective_price_net > 0 THEN round((pr.effective_price_net - (s.purchase_price + COALESCE(fdsc.cost, 0))) / pr.effective_price_net * 100, 2) END, vm.var_net_margin_min) AS net_margin_single_unit_min,
                    COALESCE(CASE WHEN s.purchase_price > 0 AND pr.effective_price_net > 0 THEN round((pr.effective_price_net - (s.purchase_price + COALESCE(fdsc.cost, 0))) / pr.effective_price_net * 100, 2) END, vm.var_net_margin_max) AS net_margin_single_unit_max,
                    ph.latest_price_change AS price_last_updated_at,
                    cph.latest_cost_price_change AS cost_price_last_updated_at,
                    COALESCE(NULLIF(round(p.price, {$pence}), 0), vm.var_price_min, 0) AS displayed_price,
                    COALESCE(NULLIF(round(pr.effective_price, {$pence}), 0), vm.var_effective_price_min, 0) AS displayed_effective_price,
                    COALESCE(vm.var_available_stock, GREATEST(COALESCE(si.available, p.stock, 0), 0)) AS displayed_available_stock,
                    COALESCE(
                        CASE WHEN COALESCE(s.purchase_price, 0) = 0 THEN round((common.net - vm.var_common_cost) / common.net * 100, {$marginDecimals}) END,
                        CASE WHEN s.purchase_price > 0 AND pr.effective_price_net > 0 THEN round((pr.effective_price_net - s.purchase_price) / pr.effective_price_net * 100, {$marginDecimals}) END
                    ) AS displayed_profit_margin
                FROM shopwired.products p
                JOIN pricing pr ON pr.id = p.id
                LEFT JOIN linnworks.stock_items si ON si.item_number = p.sku AND si.item_number IS NOT NULL AND si.item_number <> ''
                LEFT JOIN linnworks.stock_item_suppliers s ON s.stock_item_id = si.stock_item_id AND s.is_default = true AND s.purchase_price IS NOT NULL
                LEFT JOIN catalog.free_delivery_shipping_costs fdsc ON (p.custom_fields ->> 'free_delivery') = fdsc.delivery_type
                LEFT JOIN catalog.product_popularity_ranking_latest prl ON prl.parent_external_id = p.external_id
                LEFT JOIN catalog.product_popularity_ranking_config ppc ON ppc.algorithm_version = prl.algorithm_version
                LEFT JOIN product_main_cats pmc ON pmc.product_id = p.id
                LEFT JOIN vm ON vm.product_id = p.id
                LEFT JOIN price_history ph ON ph.product_id = p.id
                LEFT JOIN cost_price_history cph ON cph.product_id = p.id
                CROSS JOIN tax_config tc
                CROSS JOIN LATERAL (
                    SELECT CASE WHEN round(pr.effective_price, {$pence}) = 0 AND vm.var_common_effective_price > 0
                                THEN CASE WHEN p.vat_exclusive THEN vm.var_common_effective_price
                                          ELSE round(vm.var_common_effective_price / (1 + tc.standard_vat_rate), {$pence}) END
                           END AS net
                ) common
            )
            SELECT * FROM live_products_view
        SQL);
    }

    public function down(): void
    {
        DB::statement('DROP VIEW catalog.products_view');

        (require __DIR__ . '/' . self::PREVIOUS_VIEW_MIGRATION)->up();
    }
};

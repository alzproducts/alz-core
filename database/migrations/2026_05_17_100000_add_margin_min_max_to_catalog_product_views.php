<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::statement('DROP VIEW IF EXISTS catalog.products_view');
        DB::statement('DROP VIEW IF EXISTS catalog.product_variations_view');

        DB::statement(<<<'SQL'
            CREATE VIEW catalog.product_variations_view AS

            WITH RECURSIVE tax_config AS (
                SELECT 0.20 AS standard_vat_rate
            ),

            base_pricing AS (
                SELECT
                    v.id,
                    COALESCE(v.price, p.price) AS price,
                    COALESCE(v.sale_price, p.sale_price) AS sale_price,
                    p.vat_exclusive
                FROM shopwired.product_variations v
                INNER JOIN shopwired.products p ON p.id = v.product_id
            ),

            pricing AS (
                SELECT
                    bp.id,
                    bp.price,
                    bp.sale_price,
                    (bp.sale_price IS NOT NULL AND bp.sale_price > 0 AND bp.sale_price < bp.price) AS is_on_sale,
                    CASE
                        WHEN bp.sale_price IS NOT NULL AND bp.sale_price > 0 AND bp.sale_price < bp.price
                            THEN bp.sale_price
                        ELSE bp.price
                    END AS effective_price,
                    CASE
                        WHEN bp.sale_price IS NOT NULL AND bp.sale_price > 0 AND bp.sale_price < bp.price
                            THEN CASE WHEN bp.vat_exclusive THEN bp.sale_price ELSE bp.sale_price / (1 + tc.standard_vat_rate) END
                        ELSE CASE WHEN bp.vat_exclusive THEN bp.price ELSE bp.price / (1 + tc.standard_vat_rate) END
                    END AS effective_price_net
                FROM base_pricing bp
                CROSS JOIN tax_config tc
            ),

            main_cats AS (
                SELECT c.external_id
                FROM shopwired.categories c
                WHERE c.custom_fields @> '{"is_main_category": true}'::jsonb
            ),

            ancestors(cat_id, ancestor_id) AS (
                SELECT c.external_id, c.external_id
                FROM shopwired.categories c

                UNION ALL

                SELECT a.cat_id, pid.val::int
                FROM ancestors a
                JOIN shopwired.categories c ON c.external_id = a.ancestor_id
                CROSS JOIN LATERAL jsonb_array_elements_text(c.parent_ids) AS pid(val)
            ),

            cat_main_map AS (
                SELECT DISTINCT a.cat_id, a.ancestor_id AS main_cat_id
                FROM ancestors a
                INNER JOIN main_cats mc ON mc.external_id = a.ancestor_id
            )

            SELECT
                v.id,
                v.product_id,
                v.product_external_id,
                v.external_id,
                v.sku,
                v.stock,
                COALESCE(si.available, v.stock, 0) AS available_stock,
                COALESCE(si.quantity, v.stock, 0) AS physical_stock,
                v.weight,
                v.gtin,
                v.mpn,
                v.image_index,
                v.options,
                v.created_at,
                v.updated_at,

                v.price AS raw_price,
                v.sale_price AS raw_sale_price,

                pr.price,
                pr.sale_price,
                pr.is_on_sale,
                pr.effective_price,

                s.purchase_price AS cost_price,

                CASE
                    WHEN s.purchase_price > 0 AND pr.effective_price_net > 0
                        THEN ROUND((pr.effective_price_net - s.purchase_price) / pr.effective_price_net * 100, 2)
                    ELSE NULL
                END AS profit_margin,

                srl.calculated_sort_order AS popularity_rank,
                spc.max_rank              AS popularity_max,

                s.supplier_name AS default_supplier_name,

                s.purchase_price * GREATEST(COALESCE(si.available, v.stock, 0), 0) AS stock_value,

                CASE
                    WHEN s.purchase_price > 0 AND pr.effective_price_net > 0
                        THEN ROUND(
                            (pr.effective_price_net - (s.purchase_price + COALESCE(fdsc.cost, 0)))
                            / pr.effective_price_net * 100,
                            2
                        )
                    ELSE NULL
                END AS net_margin_single_unit,

                CASE
                    WHEN v.options IS NOT NULL AND jsonb_array_length(v.options) > 0
                        THEN COALESCE(
                            p.title || ' - ' || (
                                SELECT string_agg(elem->>'value_name', ' ' ORDER BY ordinality)
                                FROM jsonb_array_elements(v.options) WITH ORDINALITY AS t(elem, ordinality)
                            ),
                            p.title
                        )
                    ELSE p.title
                END AS variation_title,

                p.is_active              AS parent_is_active,

                (p.custom_fields->>'free_delivery' IS NOT NULL
                 AND p.custom_fields->>'free_delivery' != ''
                 AND p.custom_fields->>'free_delivery' != 'none') AS parent_has_free_delivery,

                COALESCE(
                    (SELECT jsonb_agg(sub.main_cat_id)
                     FROM (
                         SELECT DISTINCT cmm.main_cat_id
                         FROM jsonb_array_elements_text(p.category_ids) AS elem(cat_id)
                         JOIN cat_main_map cmm ON cmm.cat_id = elem.cat_id::int
                         ORDER BY cmm.main_cat_id
                     ) sub
                    ),
                    '[]'::jsonb
                ) AS parent_main_category_ids

            FROM shopwired.product_variations v
            INNER JOIN pricing pr ON pr.id = v.id
            INNER JOIN shopwired.products p ON p.id = v.product_id
            LEFT JOIN linnworks.stock_items si
                ON si.item_number = v.sku
                AND si.item_number IS NOT NULL
                AND si.item_number != ''
            LEFT JOIN linnworks.stock_item_suppliers s
                ON s.stock_item_id = si.stock_item_id
                AND s.is_default = true
                AND s.purchase_price IS NOT NULL
            LEFT JOIN catalog.sku_popularity_ranking_latest srl
                ON srl.live_sku = v.sku
            LEFT JOIN catalog.sku_popularity_ranking_config spc
                ON spc.algorithm_version = srl.algorithm_version
            LEFT JOIN catalog.free_delivery_shipping_costs fdsc
                ON p.custom_fields->>'free_delivery' = fdsc.delivery_type
        SQL);

        DB::statement(<<<'SQL'
            CREATE VIEW catalog.products_view AS

            WITH RECURSIVE tax_config AS (
                SELECT 0.20 AS standard_vat_rate
            ),

            pricing AS (
                SELECT
                    p.id,
                    p.price,
                    p.sale_price,
                    p.vat_exclusive,
                    (p.sale_price IS NOT NULL AND p.sale_price > 0 AND p.sale_price < p.price) AS is_on_sale,
                    CASE
                        WHEN p.sale_price IS NOT NULL AND p.sale_price > 0 AND p.sale_price < p.price
                            THEN p.sale_price
                        ELSE p.price
                    END AS effective_price,
                    CASE
                        WHEN p.sale_price IS NOT NULL AND p.sale_price > 0 AND p.sale_price < p.price
                            THEN CASE WHEN p.vat_exclusive THEN p.sale_price ELSE p.sale_price / (1 + tc.standard_vat_rate) END
                        ELSE CASE WHEN p.vat_exclusive THEN p.price ELSE p.price / (1 + tc.standard_vat_rate) END
                    END AS effective_price_net
                FROM shopwired.products p
                CROSS JOIN tax_config tc
            ),

            parent_margins AS (
                SELECT
                    p.id,
                    CASE
                        WHEN s.purchase_price > 0 AND pr.effective_price_net > 0
                            THEN ROUND((pr.effective_price_net - s.purchase_price) / pr.effective_price_net * 100, 2)
                        ELSE NULL
                    END AS parent_profit_margin,
                    CASE
                        WHEN s.purchase_price > 0 AND pr.effective_price_net > 0
                            THEN ROUND(
                                (pr.effective_price_net - (s.purchase_price + COALESCE(fdsc.cost, 0)))
                                / pr.effective_price_net * 100,
                                2
                            )
                        ELSE NULL
                    END AS parent_net_margin
                FROM shopwired.products p
                INNER JOIN pricing pr ON pr.id = p.id
                LEFT JOIN linnworks.stock_items si
                    ON si.item_number = p.sku
                    AND si.item_number IS NOT NULL
                    AND si.item_number != ''
                LEFT JOIN linnworks.stock_item_suppliers s
                    ON s.stock_item_id = si.stock_item_id
                    AND s.is_default = true
                    AND s.purchase_price IS NOT NULL
                LEFT JOIN catalog.free_delivery_shipping_costs fdsc
                    ON p.custom_fields->>'free_delivery' = fdsc.delivery_type
            ),

            main_cats AS (
                SELECT c.external_id
                FROM shopwired.categories c
                WHERE c.custom_fields @> '{"is_main_category": true}'::jsonb
            ),

            ancestors(cat_id, ancestor_id) AS (
                SELECT c.external_id, c.external_id
                FROM shopwired.categories c

                UNION ALL

                SELECT a.cat_id, pid.val::int
                FROM ancestors a
                JOIN shopwired.categories c ON c.external_id = a.ancestor_id
                CROSS JOIN LATERAL jsonb_array_elements_text(c.parent_ids) AS pid(val)
            ),

            cat_main_map AS (
                SELECT DISTINCT a.cat_id, a.ancestor_id AS main_cat_id
                FROM ancestors a
                INNER JOIN main_cats mc ON mc.external_id = a.ancestor_id
            )

            SELECT
                p.id,
                p.external_id,
                p.sku,
                p.gtin,
                p.title,
                p.description,
                p.slug,
                p.url,
                p.price,
                p.sale_price,
                p.compare_price,
                COALESCE(si.quantity, p.stock) AS stock,
                COALESCE(si.available, p.stock, 0) AS available_stock,
                COALESCE(si.quantity, p.stock, 0) AS physical_stock,
                p.is_active,
                p.vat_exclusive,
                p.vat_relief,
                p.weight,
                p.meta_title,
                p.meta_description,
                p.category_ids,
                p.images,
                p.custom_fields,
                p.filters,
                p.sort_order,
                p.shopwired_created_at,
                p.shopwired_updated_at,
                p.created_at,
                p.updated_at,

                pr.is_on_sale,
                pr.effective_price,

                s.purchase_price AS cost_price,

                pm.parent_profit_margin AS profit_margin,

                (p.custom_fields->>'free_delivery' IS NOT NULL
                 AND p.custom_fields->>'free_delivery' != ''
                 AND p.custom_fields->>'free_delivery' != 'none') AS has_free_delivery,

                COALESCE(
                    (SELECT jsonb_agg(sub.main_cat_id)
                     FROM (
                         SELECT DISTINCT cmm.main_cat_id
                         FROM jsonb_array_elements_text(p.category_ids) AS elem(cat_id)
                         JOIN cat_main_map cmm ON cmm.cat_id = elem.cat_id::int
                         ORDER BY cmm.main_cat_id
                     ) sub
                    ),
                    '[]'::jsonb
                ) AS main_category_ids,

                prl.calculated_sort_order AS popularity_rank,
                ppc.max_rank              AS popularity_max,

                COALESCE(pm.parent_profit_margin, vm.var_profit_margin_min) AS profit_margin_min,
                COALESCE(pm.parent_profit_margin, vm.var_profit_margin_max) AS profit_margin_max,
                COALESCE(pm.parent_net_margin,    vm.var_net_margin_min)   AS net_margin_single_unit_min,
                COALESCE(pm.parent_net_margin,    vm.var_net_margin_max)   AS net_margin_single_unit_max

            FROM shopwired.products p
            INNER JOIN pricing pr ON pr.id = p.id
            INNER JOIN parent_margins pm ON pm.id = p.id
            LEFT JOIN linnworks.stock_items si
                ON si.item_number = p.sku
                AND si.item_number IS NOT NULL
                AND si.item_number != ''
            LEFT JOIN linnworks.stock_item_suppliers s
                ON s.stock_item_id = si.stock_item_id
                AND s.is_default = true
                AND s.purchase_price IS NOT NULL
            LEFT JOIN catalog.product_popularity_ranking_latest prl
                ON prl.parent_external_id = p.external_id
            LEFT JOIN catalog.product_popularity_ranking_config ppc
                ON ppc.algorithm_version = prl.algorithm_version
            LEFT JOIN LATERAL (
                SELECT
                    MIN(pv.profit_margin)          AS var_profit_margin_min,
                    MAX(pv.profit_margin)          AS var_profit_margin_max,
                    MIN(pv.net_margin_single_unit) AS var_net_margin_min,
                    MAX(pv.net_margin_single_unit) AS var_net_margin_max
                FROM catalog.product_variations_view pv
                WHERE pv.product_id = p.id
            ) vm ON true
        SQL);
    }

    public function down(): void
    {
        DB::statement('DROP VIEW IF EXISTS catalog.products_view');
        DB::statement('DROP VIEW IF EXISTS catalog.product_variations_view');

        DB::statement(<<<'SQL'
            CREATE VIEW catalog.product_variations_view AS

            WITH RECURSIVE tax_config AS (
                SELECT 0.20 AS standard_vat_rate
            ),

            base_pricing AS (
                SELECT
                    v.id,
                    COALESCE(v.price, p.price) AS price,
                    COALESCE(v.sale_price, p.sale_price) AS sale_price,
                    p.vat_exclusive
                FROM shopwired.product_variations v
                INNER JOIN shopwired.products p ON p.id = v.product_id
            ),

            pricing AS (
                SELECT
                    bp.id,
                    bp.price,
                    bp.sale_price,
                    (bp.sale_price IS NOT NULL AND bp.sale_price > 0 AND bp.sale_price < bp.price) AS is_on_sale,
                    CASE
                        WHEN bp.sale_price IS NOT NULL AND bp.sale_price > 0 AND bp.sale_price < bp.price
                            THEN bp.sale_price
                        ELSE bp.price
                    END AS effective_price,
                    CASE
                        WHEN bp.sale_price IS NOT NULL AND bp.sale_price > 0 AND bp.sale_price < bp.price
                            THEN CASE WHEN bp.vat_exclusive THEN bp.sale_price ELSE bp.sale_price / (1 + tc.standard_vat_rate) END
                        ELSE CASE WHEN bp.vat_exclusive THEN bp.price ELSE bp.price / (1 + tc.standard_vat_rate) END
                    END AS effective_price_net
                FROM base_pricing bp
                CROSS JOIN tax_config tc
            ),

            main_cats AS (
                SELECT c.external_id
                FROM shopwired.categories c
                WHERE c.custom_fields @> '{"is_main_category": true}'::jsonb
            ),

            ancestors(cat_id, ancestor_id) AS (
                SELECT c.external_id, c.external_id
                FROM shopwired.categories c

                UNION ALL

                SELECT a.cat_id, pid.val::int
                FROM ancestors a
                JOIN shopwired.categories c ON c.external_id = a.ancestor_id
                CROSS JOIN LATERAL jsonb_array_elements_text(c.parent_ids) AS pid(val)
            ),

            cat_main_map AS (
                SELECT DISTINCT a.cat_id, a.ancestor_id AS main_cat_id
                FROM ancestors a
                INNER JOIN main_cats mc ON mc.external_id = a.ancestor_id
            )

            SELECT
                v.id,
                v.product_id,
                v.product_external_id,
                v.external_id,
                v.sku,
                v.stock,
                COALESCE(si.available, v.stock, 0) AS available_stock,
                COALESCE(si.quantity, v.stock, 0) AS physical_stock,
                v.weight,
                v.gtin,
                v.mpn,
                v.image_index,
                v.options,
                v.created_at,
                v.updated_at,

                v.price AS raw_price,
                v.sale_price AS raw_sale_price,

                pr.price,
                pr.sale_price,
                pr.is_on_sale,
                pr.effective_price,

                s.purchase_price AS cost_price,

                CASE
                    WHEN s.purchase_price > 0 AND pr.effective_price_net > 0
                        THEN ROUND((pr.effective_price_net - s.purchase_price) / pr.effective_price_net * 100, 2)
                    ELSE NULL
                END AS profit_margin,

                srl.calculated_sort_order AS popularity_rank,
                spc.max_rank              AS popularity_max,

                s.supplier_name AS default_supplier_name,

                s.purchase_price * GREATEST(COALESCE(si.available, v.stock, 0), 0) AS stock_value,

                CASE
                    WHEN s.purchase_price > 0 AND pr.effective_price_net > 0
                        THEN ROUND(
                            (pr.effective_price_net - (s.purchase_price + COALESCE(fdsc.cost, 0)))
                            / pr.effective_price_net * 100,
                            2
                        )
                    ELSE NULL
                END AS net_margin_single_unit,

                CASE
                    WHEN v.options IS NOT NULL AND jsonb_array_length(v.options) > 0
                        THEN COALESCE(
                            p.title || ' - ' || (
                                SELECT string_agg(elem->>'value_name', ' ' ORDER BY ordinality)
                                FROM jsonb_array_elements(v.options) WITH ORDINALITY AS t(elem, ordinality)
                            ),
                            p.title
                        )
                    ELSE p.title
                END AS variation_title,

                p.is_active              AS parent_is_active,

                (p.custom_fields->>'free_delivery' IS NOT NULL
                 AND p.custom_fields->>'free_delivery' != ''
                 AND p.custom_fields->>'free_delivery' != 'none') AS parent_has_free_delivery,

                COALESCE(
                    (SELECT jsonb_agg(sub.main_cat_id)
                     FROM (
                         SELECT DISTINCT cmm.main_cat_id
                         FROM jsonb_array_elements_text(p.category_ids) AS elem(cat_id)
                         JOIN cat_main_map cmm ON cmm.cat_id = elem.cat_id::int
                         ORDER BY cmm.main_cat_id
                     ) sub
                    ),
                    '[]'::jsonb
                ) AS parent_main_category_ids

            FROM shopwired.product_variations v
            INNER JOIN pricing pr ON pr.id = v.id
            INNER JOIN shopwired.products p ON p.id = v.product_id
            LEFT JOIN linnworks.stock_items si
                ON si.item_number = v.sku
                AND si.item_number IS NOT NULL
                AND si.item_number != ''
            LEFT JOIN linnworks.stock_item_suppliers s
                ON s.stock_item_id = si.stock_item_id
                AND s.is_default = true
                AND s.purchase_price IS NOT NULL
            LEFT JOIN catalog.sku_popularity_ranking_latest srl
                ON srl.live_sku = v.sku
            LEFT JOIN catalog.sku_popularity_ranking_config spc
                ON spc.algorithm_version = srl.algorithm_version
            LEFT JOIN catalog.free_delivery_shipping_costs fdsc
                ON p.custom_fields->>'free_delivery' = fdsc.delivery_type
        SQL);

        DB::statement(<<<'SQL'
            CREATE VIEW catalog.products_view AS

            WITH RECURSIVE tax_config AS (
                SELECT 0.20 AS standard_vat_rate
            ),

            pricing AS (
                SELECT
                    p.id,
                    p.price,
                    p.sale_price,
                    p.vat_exclusive,
                    (p.sale_price IS NOT NULL AND p.sale_price > 0 AND p.sale_price < p.price) AS is_on_sale,
                    CASE
                        WHEN p.sale_price IS NOT NULL AND p.sale_price > 0 AND p.sale_price < p.price
                            THEN p.sale_price
                        ELSE p.price
                    END AS effective_price,
                    CASE
                        WHEN p.sale_price IS NOT NULL AND p.sale_price > 0 AND p.sale_price < p.price
                            THEN CASE WHEN p.vat_exclusive THEN p.sale_price ELSE p.sale_price / (1 + tc.standard_vat_rate) END
                        ELSE CASE WHEN p.vat_exclusive THEN p.price ELSE p.price / (1 + tc.standard_vat_rate) END
                    END AS effective_price_net
                FROM shopwired.products p
                CROSS JOIN tax_config tc
            ),

            main_cats AS (
                SELECT c.external_id
                FROM shopwired.categories c
                WHERE c.custom_fields @> '{"is_main_category": true}'::jsonb
            ),

            ancestors(cat_id, ancestor_id) AS (
                SELECT c.external_id, c.external_id
                FROM shopwired.categories c

                UNION ALL

                SELECT a.cat_id, pid.val::int
                FROM ancestors a
                JOIN shopwired.categories c ON c.external_id = a.ancestor_id
                CROSS JOIN LATERAL jsonb_array_elements_text(c.parent_ids) AS pid(val)
            ),

            cat_main_map AS (
                SELECT DISTINCT a.cat_id, a.ancestor_id AS main_cat_id
                FROM ancestors a
                INNER JOIN main_cats mc ON mc.external_id = a.ancestor_id
            )

            SELECT
                p.id,
                p.external_id,
                p.sku,
                p.gtin,
                p.title,
                p.description,
                p.slug,
                p.url,
                p.price,
                p.sale_price,
                p.compare_price,
                COALESCE(si.quantity, p.stock) AS stock,
                COALESCE(si.available, p.stock, 0) AS available_stock,
                COALESCE(si.quantity, p.stock, 0) AS physical_stock,
                p.is_active,
                p.vat_exclusive,
                p.vat_relief,
                p.weight,
                p.meta_title,
                p.meta_description,
                p.category_ids,
                p.images,
                p.custom_fields,
                p.filters,
                p.sort_order,
                p.shopwired_created_at,
                p.shopwired_updated_at,
                p.created_at,
                p.updated_at,

                pr.is_on_sale,
                pr.effective_price,

                s.purchase_price AS cost_price,

                CASE
                    WHEN s.purchase_price > 0 AND pr.effective_price_net > 0
                        THEN ROUND((pr.effective_price_net - s.purchase_price) / pr.effective_price_net * 100, 2)
                    ELSE NULL
                END AS profit_margin,

                (p.custom_fields->>'free_delivery' IS NOT NULL
                 AND p.custom_fields->>'free_delivery' != ''
                 AND p.custom_fields->>'free_delivery' != 'none') AS has_free_delivery,

                COALESCE(
                    (SELECT jsonb_agg(sub.main_cat_id)
                     FROM (
                         SELECT DISTINCT cmm.main_cat_id
                         FROM jsonb_array_elements_text(p.category_ids) AS elem(cat_id)
                         JOIN cat_main_map cmm ON cmm.cat_id = elem.cat_id::int
                         ORDER BY cmm.main_cat_id
                     ) sub
                    ),
                    '[]'::jsonb
                ) AS main_category_ids,

                prl.calculated_sort_order AS popularity_rank,
                ppc.max_rank              AS popularity_max,

                CASE
                    WHEN s.purchase_price > 0 AND pr.effective_price_net > 0
                        THEN ROUND(
                            (pr.effective_price_net - (s.purchase_price + COALESCE(fdsc.cost, 0)))
                            / pr.effective_price_net * 100,
                            2
                        )
                    ELSE NULL
                END AS net_margin_single_unit

            FROM shopwired.products p
            INNER JOIN pricing pr ON pr.id = p.id
            LEFT JOIN linnworks.stock_items si
                ON si.item_number = p.sku
                AND si.item_number IS NOT NULL
                AND si.item_number != ''
            LEFT JOIN linnworks.stock_item_suppliers s
                ON s.stock_item_id = si.stock_item_id
                AND s.is_default = true
                AND s.purchase_price IS NOT NULL
            LEFT JOIN catalog.product_popularity_ranking_latest prl
                ON prl.parent_external_id = p.external_id
            LEFT JOIN catalog.product_popularity_ranking_config ppc
                ON ppc.algorithm_version = prl.algorithm_version
            LEFT JOIN catalog.free_delivery_shipping_costs fdsc
                ON p.custom_fields->>'free_delivery' = fdsc.delivery_type
        SQL);
    }
};

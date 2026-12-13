<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The monthly Ads Exclude rule as a function: one row per active ShopWired parent product, saying whether the rule
 * and its overrides exclude it. Each product is judged over its product SKU and every variation SKU summed, so a weak
 * variation of a popular product is never excluded on its own. Sales, costs and refunds follow the product profit
 * report: web gross profit is CHECKOUT net sales less cost, absorbed delivery and refunds, with returned units taken
 * out of their line. PMax spend is Google spend on the given campaign, matched to a SKU case-insensitively.
 *
 * The rule never excludes a product with any account sale line in the window, any sale line missing its cost price
 * (its profit is unreliable), no PMax spend in the recent months, or the skipped category, and a credit tier 1 or 2
 * product is protected whether the ranking or its published custom_label_0 says so. A SKU shared by two parent products is matched to neither. An override names a SKU and holds for that SKU's
 * whole product; never_exclude beats force_exclude.
 *
 * @see 2026_12_05_300000_create_catalog_order_lines_and_line_costs_between_functions
 * @see 2026_12_12_200000_create_catalog_ads_exclusion_overrides_table
 */
return new class extends Migration {
    private const string FUNCTION = 'catalog.ads_exclude_decisions(date, date, date, bigint, numeric, bigint, text[])';

    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE FUNCTION catalog.ads_exclude_decisions(
                window_start date,
                recent_start date,
                window_end date,
                pmax_campaign_id bigint,
                min_pmax_spend numeric,
                skipped_category_id bigint,
                protected_credit_tiers text[]
            )
            RETURNS TABLE (
                external_id bigint,
                exclude boolean
            )
            LANGUAGE sql
            STABLE
            SECURITY DEFINER
            SET search_path = ''
            AS $fn$
            WITH
            b AS MATERIALIZED (
                SELECT
                    window_start::timestamp AT TIME ZONE 'Europe/London' AS placed_from,
                    recent_start::timestamp AT TIME ZONE 'Europe/London' AS recent_from,
                    window_end::timestamp AT TIME ZONE 'Europe/London' AS placed_before
            ),
            sku_parent AS MATERIALIZED (
                SELECT k.sku_key, min(k.parent_id) AS parent_id
                FROM (
                    SELECT lower(p.sku) AS sku_key, p.external_id AS parent_id
                    FROM shopwired.products p
                    WHERE p.sku IS NOT NULL
                    UNION
                    SELECT lower(v.sku), v.product_external_id
                    FROM shopwired.product_variations v
                    WHERE v.sku IS NOT NULL
                ) k
                GROUP BY k.sku_key
                HAVING count(DISTINCT k.parent_id) = 1
            ),
            line_cost AS MATERIALIZED (
                SELECT c.shopwired_order_line_id, c.unit_cost
                FROM b CROSS JOIN LATERAL catalog.order_line_costs_between(b.placed_from, b.placed_before) c
            ),
            adjustment AS MATERIALIZED (
                SELECT a.shopwired_order_line_id, a.returned_units, a.refunds
                FROM b CROSS JOIN LATERAL catalog.product_profit_line_adjustments_between(b.placed_from, b.placed_before) a
            ),
            line AS MATERIALIZED (
                SELECT
                    sp.parent_id,
                    l.payment_type,
                    l.placed_at >= b.recent_from AS recent,
                    CASE WHEN r.returned = 0 THEN l.net_sales ELSE l.net_sales * k.quantity / l.quantity END AS net_sales,
                    c.unit_cost * k.quantity AS cost,
                    coalesce(l.absorbed_delivery_estimate, 0) AS absorbed_delivery_estimate,
                    coalesce(a.refunds, 0) AS refunds
                FROM b
                JOIN catalog.product_profit_sale_lines l ON l.placed_at >= b.placed_from AND l.placed_at < b.placed_before
                JOIN sku_parent sp ON sp.sku_key = lower(l.sku)
                LEFT JOIN line_cost c ON c.shopwired_order_line_id = l.shopwired_order_line_id
                LEFT JOIN adjustment a ON a.shopwired_order_line_id = l.shopwired_order_line_id
                CROSS JOIN LATERAL (SELECT coalesce(a.returned_units, 0) AS returned) r
                CROSS JOIN LATERAL (SELECT l.quantity - r.returned AS quantity) k
            ),
            web AS (
                SELECT
                    line.parent_id,
                    sum(g.gross_profit) AS gross_profit,
                    coalesce(sum(g.gross_profit) FILTER (WHERE line.recent), 0) AS recent_gross_profit
                FROM line
                CROSS JOIN LATERAL (
                    SELECT line.net_sales - coalesce(line.cost, 0) - line.absorbed_delivery_estimate - line.refunds
                        AS gross_profit
                ) g
                WHERE line.payment_type = 'CHECKOUT'
                GROUP BY line.parent_id
            ),
            account AS (
                SELECT DISTINCT line.parent_id
                FROM line
                WHERE line.payment_type = 'ACCOUNT'
            ),
            uncosted AS (
                SELECT DISTINCT line.parent_id
                FROM line
                WHERE line.cost IS NULL
            ),
            spend AS (
                SELECT
                    sp.parent_id,
                    sum(s.cost) AS spend,
                    coalesce(sum(s.cost) FILTER (WHERE s.date >= recent_start), 0) AS recent_spend
                FROM marketing.ad_product_daily_spend s
                JOIN sku_parent sp ON sp.sku_key = lower(s.product_item_id)
                WHERE s.platform = 'google'
                    AND s.campaign_id = pmax_campaign_id
                    AND s.date >= window_start
                    AND s.date < window_end
                GROUP BY sp.parent_id
            ),
            override AS (
                SELECT
                    sp.parent_id,
                    bool_or(o.mode = 'never_exclude') AS never_exclude,
                    bool_or(o.mode = 'force_exclude') AS force_exclude
                FROM catalog.ads_exclusion_overrides o
                JOIN sku_parent sp ON sp.sku_key = lower(o.sku)
                GROUP BY sp.parent_id
            )
            SELECT
                pv.external_id,
                CASE
                    WHEN o.never_exclude THEN false
                    WHEN o.force_exclude THEN true
                    ELSE coalesce(
                        s.spend >= min_pmax_spend
                            AND s.spend >= coalesce(w.gross_profit, 0)
                            AND s.recent_spend > 0
                            AND s.recent_spend >= coalesce(w.recent_gross_profit, 0)
                            AND a.parent_id IS NULL
                            AND NOT EXISTS (
                                SELECT 1
                                FROM jsonb_array_elements_text(coalesce(pv.category_ids, '[]'::jsonb)) c(category_id)
                                WHERE c.category_id = skipped_category_id::text
                            )
                            AND u.parent_id IS NULL
                            AND NOT (coalesce(cr.credit_tier, '') = ANY (protected_credit_tiers))
                            AND NOT (coalesce(pv.custom_fields->>'custom_label_0', '') = ANY (protected_credit_tiers)),
                        false
                    )
                END AS exclude
            FROM catalog.products_view pv
            LEFT JOIN spend s ON s.parent_id = pv.external_id
            LEFT JOIN web w ON w.parent_id = pv.external_id
            LEFT JOIN account a ON a.parent_id = pv.external_id
            LEFT JOIN uncosted u ON u.parent_id = pv.external_id
            LEFT JOIN override o ON o.parent_id = pv.external_id
            LEFT JOIN catalog.credit_product_popularity_ranking_latest cr ON cr.parent_external_id = pv.external_id
            WHERE pv.is_active = true
            $fn$
            SQL);

        // intentional: the function reads the staff-only overrides table, so authenticated gets no EXECUTE.
        DB::statement('ALTER FUNCTION ' . self::FUNCTION . ' OWNER TO postgres');
        DB::statement('REVOKE ALL ON FUNCTION ' . self::FUNCTION . ' FROM PUBLIC, anon, authenticated');
        DB::statement('GRANT EXECUTE ON FUNCTION ' . self::FUNCTION . ' TO service_role');
    }

    public function down(): void
    {
        DB::statement('DROP FUNCTION IF EXISTS ' . self::FUNCTION);
    }
};

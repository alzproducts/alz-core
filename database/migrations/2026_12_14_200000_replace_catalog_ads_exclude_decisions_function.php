<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Rewrites the monthly Ads Exclude rule so it finishes in production. The rule is unchanged: one row per active
 * ShopWired parent product, saying whether the rule and its overrides exclude it, judged over the product SKU and every
 * variation SKU summed. Sales, costs and refunds now come from one call to catalog.product_profit_daily_between, the
 * product profit report's figures per live SKU and day, so the order range is bound to the function's own parameters.
 * Every SKU, whether sold, spent on or overridden, first takes the live SKU its exact-case catalog.sku_aliases entry
 * names, as the profit figures do, and is then matched to a product case-insensitively: a live product or variation SKU
 * first, otherwise an old SKU through catalog.sku_aliases, so sales and spend under a renamed SKU count toward the
 * product that now holds it. A SKU shared by two parent products is matched to neither.
 *
 * The function is PL/pgSQL with plan_cache_mode force_custom_plan, so each call is planned with its real window.
 *
 * The values below are the rule's fixed business values; the SQL refers to them only by name. The tuning values are
 * the function's parameters, passed from catalog.ads_exclude in config.
 *
 * @see 2026_12_13_100000_create_catalog_ads_exclude_decisions_function
 * @see 2026_12_14_100000_speed_up_catalog_product_profit_between_functions
 */
return new class extends Migration {
    /** Month windows start and end at midnight in the business's own time zone. */
    private const string BUSINESS_TIMEZONE = 'Europe/London';

    /** Web checkout orders: the sales whose gross profit PMax spend is weighed against. */
    private const string WEB_PAYMENT_TYPE = 'CHECKOUT';

    /** Credit account orders: any one in the window keeps the product out of the label. */
    private const string ACCOUNT_PAYMENT_TYPE = 'ACCOUNT';

    /** The ad platform whose spend counts. */
    private const string SPEND_PLATFORM = 'google';

    /** The recent months count only when PMax spend in them is above this amount. */
    private const string RECENT_PMAX_SPEND_ABOVE = '0';

    /** Override modes; never_exclude beats force_exclude, and both beat the rule. */
    private const string NEVER_EXCLUDE = 'never_exclude';

    private const string FORCE_EXCLUDE = 'force_exclude';

    /** The product custom field the credit tier is published in, protected alongside the ranking's tier. */
    private const string CREDIT_TIER_LABEL_FIELD = 'custom_label_0';

    /** Every business value below is a {NAME} placeholder for a constant above. */
    private const string REPLACE_FUNCTION = <<<'SQL'
        CREATE OR REPLACE FUNCTION catalog.ads_exclude_decisions(
            window_start date, recent_start date, window_end date, pmax_campaign_id bigint,
            min_pmax_spend numeric, skipped_category_id bigint, protected_credit_tiers text[]
        )
        RETURNS TABLE (external_id bigint, exclude boolean)
        LANGUAGE plpgsql
        STABLE
        SECURITY DEFINER
        SET search_path = ''
        SET plan_cache_mode = force_custom_plan
        AS $fn$
        #variable_conflict use_column
        BEGIN
        RETURN QUERY
        WITH
        sku_owner AS MATERIALIZED (
            SELECT lower(p.sku) AS sku_key, p.external_id::bigint AS parent_id
            FROM catalog.products_view p
            WHERE p.sku IS NOT NULL
            UNION
            SELECT lower(v.sku), v.product_external_id::bigint
            FROM catalog.product_variations_view v
            WHERE v.sku IS NOT NULL
        ),
        alias AS MATERIALIZED (
            SELECT a.map_sku, a.live_sku
            FROM catalog.sku_aliases a
        ),
        live_sku_parent AS (
            SELECT o.sku_key, min(o.parent_id) AS parent_id
            FROM sku_owner o
            GROUP BY o.sku_key
            HAVING count(DISTINCT o.parent_id) = 1
        ),
        renamed_sku_parent AS (
            SELECT lower(a.map_sku) AS sku_key, min(o.parent_id) AS parent_id
            FROM alias a
            JOIN sku_owner o ON o.sku_key = lower(a.live_sku)
            WHERE NOT EXISTS (SELECT 1 FROM sku_owner live WHERE live.sku_key = lower(a.map_sku))
            GROUP BY lower(a.map_sku)
            HAVING count(DISTINCT o.parent_id) = 1
        ),
        sku_parent AS MATERIALIZED (
            SELECT l.sku_key, l.parent_id FROM live_sku_parent l
            UNION ALL
            SELECT r.sku_key, r.parent_id FROM renamed_sku_parent r
        ),
        daily AS MATERIALIZED (
            SELECT sp.parent_id, d.payment_type, d.placed_on >= recent_start AS recent, d.gross_profit, d.lines_without_cost
            FROM catalog.product_profit_daily_between(
                window_start::timestamp AT TIME ZONE {BUSINESS_TIMEZONE},
                window_end::timestamp AT TIME ZONE {BUSINESS_TIMEZONE}
            ) d
            JOIN sku_parent sp ON sp.sku_key = lower(d.sku)
        ),
        web AS (
            SELECT d.parent_id, sum(d.gross_profit) AS gross_profit,
                coalesce(sum(d.gross_profit) FILTER (WHERE d.recent), 0) AS recent_gross_profit
            FROM daily d WHERE d.payment_type = {WEB_PAYMENT_TYPE} GROUP BY d.parent_id
        ),
        account AS (SELECT DISTINCT d.parent_id FROM daily d WHERE d.payment_type = {ACCOUNT_PAYMENT_TYPE}),
        uncosted AS (SELECT DISTINCT d.parent_id FROM daily d WHERE d.lines_without_cost > 0),
        spend AS (
            SELECT sp.parent_id, sum(s.cost) AS spend,
                coalesce(sum(s.cost) FILTER (WHERE s.date >= recent_start), 0) AS recent_spend
            FROM marketing.ad_product_daily_spend s
            LEFT JOIN alias a ON a.map_sku = s.product_item_id
            JOIN sku_parent sp ON sp.sku_key = lower(coalesce(a.live_sku, s.product_item_id))
            WHERE s.platform = {SPEND_PLATFORM} AND s.campaign_id = pmax_campaign_id AND s.date >= window_start AND s.date < window_end
            GROUP BY sp.parent_id
        ),
        override AS (
            SELECT sp.parent_id, bool_or(o.mode = {NEVER_EXCLUDE}) AS never_exclude, bool_or(o.mode = {FORCE_EXCLUDE}) AS force_exclude
            FROM catalog.ads_exclusion_overrides o
            LEFT JOIN alias a ON a.map_sku = o.sku
            JOIN sku_parent sp ON sp.sku_key = lower(coalesce(a.live_sku, o.sku))
            GROUP BY sp.parent_id
        ),
        checks AS (
            SELECT
                pv.external_id::bigint AS external_id,
                coalesce(o.never_exclude, false) AS never_exclude_override,
                coalesce(o.force_exclude, false) AS force_exclude_override,
                coalesce(s.spend >= min_pmax_spend, false) AS enough_pmax_spend,
                coalesce(s.spend >= coalesce(w.gross_profit, 0), false) AS loses_money_over_window,
                coalesce(s.recent_spend > {RECENT_PMAX_SPEND_ABOVE}::numeric, false) AS has_recent_pmax_spend,
                coalesce(s.recent_spend >= coalesce(w.recent_gross_profit, 0), false) AS loses_money_recently,
                a.parent_id IS NOT NULL AS has_account_sales,
                EXISTS (
                    SELECT 1 FROM jsonb_array_elements_text(coalesce(pv.category_ids, '[]'::jsonb)) c(category_id)
                    WHERE c.category_id = skipped_category_id::text
                ) AS in_skipped_category,
                u.parent_id IS NOT NULL AS missing_cost,
                coalesce(
                    coalesce(cr.credit_tier, '') = ANY (protected_credit_tiers)
                        OR coalesce(pv.custom_fields->>{CREDIT_TIER_LABEL_FIELD}, '') = ANY (protected_credit_tiers),
                    false
                ) AS credit_tier_protected
            FROM catalog.products_view pv
            LEFT JOIN spend s ON s.parent_id = pv.external_id
            LEFT JOIN web w ON w.parent_id = pv.external_id
            LEFT JOIN account a ON a.parent_id = pv.external_id
            LEFT JOIN uncosted u ON u.parent_id = pv.external_id
            LEFT JOIN override o ON o.parent_id = pv.external_id
            LEFT JOIN catalog.credit_product_popularity_ranking_latest cr ON cr.parent_external_id = pv.external_id
            WHERE pv.is_active = true
        )
        SELECT
            checks.external_id,
            CASE
                WHEN checks.never_exclude_override THEN false
                WHEN checks.force_exclude_override THEN true
                ELSE checks.enough_pmax_spend AND checks.loses_money_over_window AND checks.has_recent_pmax_spend
                    AND checks.loses_money_recently AND NOT checks.has_account_sales AND NOT checks.in_skipped_category
                    AND NOT checks.missing_cost AND NOT checks.credit_tier_protected
            END
        FROM checks;
        END
        $fn$
        SQL;

    /** The definition this migration replaces, restored by down(). */
    private const string PREVIOUS_FUNCTION = <<<'SQL'
        CREATE OR REPLACE FUNCTION catalog.ads_exclude_decisions(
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
                window_start::timestamp AT TIME ZONE {BUSINESS_TIMEZONE} AS placed_from,
                recent_start::timestamp AT TIME ZONE {BUSINESS_TIMEZONE} AS recent_from,
                window_end::timestamp AT TIME ZONE {BUSINESS_TIMEZONE} AS placed_before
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
            WHERE line.payment_type = {WEB_PAYMENT_TYPE}
            GROUP BY line.parent_id
        ),
        account AS (
            SELECT DISTINCT line.parent_id
            FROM line
            WHERE line.payment_type = {ACCOUNT_PAYMENT_TYPE}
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
            WHERE s.platform = {SPEND_PLATFORM}
                AND s.campaign_id = pmax_campaign_id
                AND s.date >= window_start
                AND s.date < window_end
            GROUP BY sp.parent_id
        ),
        override AS (
            SELECT
                sp.parent_id,
                bool_or(o.mode = {NEVER_EXCLUDE}) AS never_exclude,
                bool_or(o.mode = {FORCE_EXCLUDE}) AS force_exclude
            FROM catalog.ads_exclusion_overrides o
            JOIN sku_parent sp ON sp.sku_key = lower(o.sku)
            GROUP BY sp.parent_id
        ),
        checks AS (
            SELECT
                pv.external_id,
                coalesce(o.never_exclude, false) AS never_exclude_override,
                coalesce(o.force_exclude, false) AS force_exclude_override,
                coalesce(s.spend >= min_pmax_spend, false) AS enough_pmax_spend,
                coalesce(s.spend >= coalesce(w.gross_profit, 0), false) AS loses_money_over_window,
                coalesce(s.recent_spend > {RECENT_PMAX_SPEND_ABOVE}::numeric, false) AS has_recent_pmax_spend,
                coalesce(s.recent_spend >= coalesce(w.recent_gross_profit, 0), false) AS loses_money_recently,
                a.parent_id IS NOT NULL AS has_account_sales,
                EXISTS (
                    SELECT 1
                    FROM jsonb_array_elements_text(coalesce(pv.category_ids, '[]'::jsonb)) c(category_id)
                    WHERE c.category_id = skipped_category_id::text
                ) AS in_skipped_category,
                u.parent_id IS NOT NULL AS missing_cost,
                coalesce(
                    coalesce(cr.credit_tier, '') = ANY (protected_credit_tiers)
                        OR coalesce(pv.custom_fields->>{CREDIT_TIER_LABEL_FIELD}, '') = ANY (protected_credit_tiers),
                    false
                ) AS credit_tier_protected
            FROM catalog.products_view pv
            LEFT JOIN spend s ON s.parent_id = pv.external_id
            LEFT JOIN web w ON w.parent_id = pv.external_id
            LEFT JOIN account a ON a.parent_id = pv.external_id
            LEFT JOIN uncosted u ON u.parent_id = pv.external_id
            LEFT JOIN override o ON o.parent_id = pv.external_id
            LEFT JOIN catalog.credit_product_popularity_ranking_latest cr ON cr.parent_external_id = pv.external_id
            WHERE pv.is_active = true
        )
        SELECT
            checks.external_id,
            CASE
                WHEN never_exclude_override THEN false
                WHEN force_exclude_override THEN true
                ELSE enough_pmax_spend
                    AND loses_money_over_window
                    AND has_recent_pmax_spend
                    AND loses_money_recently
                    AND NOT has_account_sales
                    AND NOT in_skipped_category
                    AND NOT missing_cost
                    AND NOT credit_tier_protected
            END AS exclude
        FROM checks
        $fn$
        SQL;

    public function up(): void
    {
        // CREATE OR REPLACE keeps the owner and grants: service_role only, as the function reads the staff-only overrides.
        DB::statement($this->withBusinessValues(self::REPLACE_FUNCTION));
    }

    public function down(): void
    {
        DB::statement($this->withBusinessValues(self::PREVIOUS_FUNCTION));
    }

    /** The SQL, with each {NAME} replaced by the quoted value of the constant above. */
    private function withBusinessValues(string $sql): string
    {
        $values = [
            'BUSINESS_TIMEZONE' => self::BUSINESS_TIMEZONE,
            'WEB_PAYMENT_TYPE' => self::WEB_PAYMENT_TYPE,
            'ACCOUNT_PAYMENT_TYPE' => self::ACCOUNT_PAYMENT_TYPE,
            'SPEND_PLATFORM' => self::SPEND_PLATFORM,
            'RECENT_PMAX_SPEND_ABOVE' => self::RECENT_PMAX_SPEND_ABOVE,
            'NEVER_EXCLUDE' => self::NEVER_EXCLUDE,
            'FORCE_EXCLUDE' => self::FORCE_EXCLUDE,
            'CREDIT_TIER_LABEL_FIELD' => self::CREDIT_TIER_LABEL_FIELD,
        ];
        $replacements = [];
        foreach ($values as $name => $value) {
            $replacements['{' . $name . '}'] = "'" . str_replace("'", "''", $value) . "'";
        }

        $sql = strtr($sql, $replacements);

        if (preg_match('/\{[A-Z_]+\}/', $sql, $unknown) === 1) {
            throw new LogicException("Unknown business value {$unknown[0]} in the ads_exclude_decisions SQL");
        }

        return $sql;
    }
};

-- The monthly Ads Exclude rule: one row per active ShopWired parent product, saying whether the rule and its
-- overrides exclude it. Each product is judged over its product SKU and every variation SKU summed, so a weak
-- variation of a popular product is never excluded on its own. Sales, costs and refunds follow the product profit
-- report: web gross profit is web net sales less cost, absorbed delivery and refunds, with returned units taken out
-- of their line. A SKU shared by two parent products is matched to neither. An override names a SKU and holds for
-- that SKU's whole product.
-- The tuning values are the parameters, passed from catalog.ads_exclude in config.
-- value BUSINESS_TIMEZONE = 'Europe/London'
-- Web checkout orders: the sales whose gross profit PMax spend is weighed against.
-- value WEB_PAYMENT_TYPE = 'CHECKOUT'
-- Credit account orders: any one in the window keeps the product out of the label.
-- value ACCOUNT_PAYMENT_TYPE = 'ACCOUNT'
-- value SPEND_PLATFORM = 'google'
-- The recent months count only when PMax spend in them is above this amount.
-- value RECENT_PMAX_SPEND_ABOVE = '0'
-- Override modes; never_exclude beats force_exclude, and both beat the rule.
-- value NEVER_EXCLUDE = 'never_exclude'
-- value FORCE_EXCLUDE = 'force_exclude'
-- The product custom field the credit tier is published in, protected alongside the ranking's tier.
-- value CREDIT_TIER_LABEL_FIELD = 'custom_label_0'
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
$fn$;

-- intentional: the function reads the staff-only overrides table, so authenticated gets no EXECUTE.
REVOKE ALL ON FUNCTION catalog.ads_exclude_decisions FROM PUBLIC, anon, authenticated, service_role;
GRANT EXECUTE ON FUNCTION catalog.ads_exclude_decisions TO service_role;

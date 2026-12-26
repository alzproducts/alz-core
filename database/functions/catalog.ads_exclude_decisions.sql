-- The monthly Ads Exclude rule: one row per active ShopWired parent product, saying whether the rule and its
-- overrides exclude it. Each product is judged over its own SKU and every variation SKU summed, so a weak variation
-- of a popular product is never excluded on its own. Sales, spend and overrides under a renamed SKU count towards its
-- live SKU. A SKU shared by two parent products counts for neither.
-- The tuning values are the parameters, passed from catalog.ads_exclude in config.
-- value BUSINESS_TIMEZONE = 'Europe/London'
-- Web checkout orders: the sales whose gross profit PMax spend is weighed against.
-- value WEB_PAYMENT_TYPE = 'CHECKOUT'
-- Credit account orders: any one in the window keeps the product out of the label.
-- value ACCOUNT_PAYMENT_TYPE = 'ACCOUNT'
-- value SPEND_PLATFORM = 'google'
-- The recent months count only when PMax spend in them is above this amount.
-- value RECENT_PMAX_SPEND_ABOVE = 0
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
product AS MATERIALIZED (
    SELECT pv.external_id, pv.sku, pv.is_active, pv.category_ids, pv.custom_fields
    FROM catalog.products_view pv
),
sku_parent AS MATERIALIZED (
    SELECT k.sku_key, min(k.parent_id) AS parent_id
    FROM (
        SELECT lower(p.sku) AS sku_key, p.external_id AS parent_id
        FROM product p
        WHERE p.sku IS NOT NULL
        UNION
        SELECT lower(v.sku), v.product_external_id
        FROM catalog.product_variations_view v
        WHERE v.sku IS NOT NULL
    ) k
    GROUP BY k.sku_key
    HAVING count(DISTINCT k.parent_id) = 1
),
line AS (
    SELECT
        sp.parent_id,
        l.payment_type,
        l.placed_at >= recent_start::timestamp AT TIME ZONE {BUSINESS_TIMEZONE} AS recent,
        l.cost IS NULL AS missing_cost,
        l.net_sales - coalesce(l.cost, 0) - coalesce(l.absorbed_delivery_estimate, 0) - l.refunds AS gross_profit
    FROM catalog.product_profit_lines_between(
        window_start::timestamp AT TIME ZONE {BUSINESS_TIMEZONE},
        window_end::timestamp AT TIME ZONE {BUSINESS_TIMEZONE}
    ) l
    JOIN sku_parent sp ON sp.sku_key = lower(l.sku)
),
sales AS (
    SELECT
        line.parent_id,
        sum(line.gross_profit) FILTER (WHERE line.payment_type = {WEB_PAYMENT_TYPE}) AS web_gross_profit,
        sum(line.gross_profit) FILTER (WHERE line.payment_type = {WEB_PAYMENT_TYPE} AND line.recent) AS recent_web_gross_profit,
        bool_or(line.payment_type = {ACCOUNT_PAYMENT_TYPE}) AS has_account_sales,
        bool_or(line.missing_cost) AS missing_cost
    FROM line
    GROUP BY line.parent_id
),
spend AS (
    SELECT
        sp.parent_id,
        sum(s.ad_spend) FILTER (WHERE NOT w.recent) AS spend,
        sum(s.ad_spend) FILTER (WHERE w.recent) AS recent_spend
    FROM (VALUES (window_start, false), (recent_start, true)) w(from_date, recent)
    CROSS JOIN LATERAL catalog.product_ad_spend_between(
        w.from_date,
        window_end - 1,
        ARRAY[{SPEND_PLATFORM}],
        ARRAY[pmax_campaign_id]
    ) s
    JOIN sku_parent sp ON sp.sku_key = lower(s.sku)
    GROUP BY sp.parent_id
),
override_sku AS (
    SELECT DISTINCT ON (o.sku) o.sku, o.mode, a.live_sku
    FROM catalog.ads_exclusion_overrides o
    JOIN catalog.sku_aliases a ON lower(a.map_sku) = lower(o.sku)
    ORDER BY o.sku, (a.live_sku = a.map_sku) DESC, a.live_sku
),
override AS (
    SELECT
        sp.parent_id,
        bool_or(o.mode = {NEVER_EXCLUDE}) AS never_exclude,
        bool_or(o.mode = {FORCE_EXCLUDE}) AS force_exclude
    FROM override_sku o
    JOIN sku_parent sp ON sp.sku_key = lower(o.live_sku)
    GROUP BY sp.parent_id
),
checks AS (
    SELECT
        p.external_id,
        coalesce(o.never_exclude, false) AS never_exclude_override,
        coalesce(o.force_exclude, false) AS force_exclude_override,
        coalesce(s.spend >= min_pmax_spend, false) AS enough_pmax_spend,
        coalesce(s.spend >= coalesce(l.web_gross_profit, 0), false) AS loses_money_over_window,
        coalesce(s.recent_spend > {RECENT_PMAX_SPEND_ABOVE}, false) AS has_recent_pmax_spend,
        coalesce(s.recent_spend >= coalesce(l.recent_web_gross_profit, 0), false) AS loses_money_recently,
        coalesce(l.has_account_sales, false) AS has_account_sales,
        EXISTS (
            SELECT 1
            FROM jsonb_array_elements_text(coalesce(p.category_ids, '[]'::jsonb)) c(category_id)
            WHERE c.category_id = skipped_category_id::text
        ) AS in_skipped_category,
        coalesce(l.missing_cost, false) AS missing_cost,
        coalesce(
            coalesce(cr.credit_tier, '') = ANY (protected_credit_tiers)
                OR coalesce(p.custom_fields->>{CREDIT_TIER_LABEL_FIELD}, '') = ANY (protected_credit_tiers),
            false
        ) AS credit_tier_protected
    FROM product p
    LEFT JOIN spend s ON s.parent_id = p.external_id
    LEFT JOIN sales l ON l.parent_id = p.external_id
    LEFT JOIN override o ON o.parent_id = p.external_id
    LEFT JOIN catalog.credit_product_popularity_ranking_latest cr ON cr.parent_external_id = p.external_id
    WHERE p.is_active = true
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

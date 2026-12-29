-- intentional: PL/pgSQL with force_custom_plan, as Postgres 17 plans a SQL function's body without its dates.
-- intentional: Google stores its product ids lowercased, so an id is matched on lowercase and a live SKU beats an
-- old one that differs from it only in case.
CREATE FUNCTION catalog.product_ad_spend_between(from_date date, to_date date, platforms text[] DEFAULT NULL, campaign_ids bigint[] DEFAULT NULL)
RETURNS TABLE (
    sku text,
    is_live boolean,
    ad_spend numeric
)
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
    spend AS MATERIALIZED (
        SELECT lower(d.product_item_id) AS sku_key, sum(d.cost) AS ad_spend
        FROM marketing.ad_product_daily_spend d
        WHERE d.date BETWEEN from_date AND to_date
            AND (platforms IS NULL OR d.platform = ANY (platforms))
            AND (campaign_ids IS NULL OR d.campaign_id = ANY (campaign_ids))
        GROUP BY lower(d.product_item_id)
    ),
    live_sku AS MATERIALIZED (
        SELECT DISTINCT ON (lower(a.map_sku)) lower(a.map_sku) AS sku_key, a.live_sku
        FROM catalog.sku_aliases a
        ORDER BY lower(a.map_sku), (a.live_sku = a.map_sku) DESC, a.live_sku
    )
    SELECT coalesce(l.live_sku, s.sku_key)::text, l.live_sku IS NOT NULL, sum(s.ad_spend)
    FROM spend s
    LEFT JOIN live_sku l ON l.sku_key = s.sku_key
    GROUP BY 1, 2;
END
$fn$;

COMMENT ON FUNCTION catalog.product_ad_spend_between IS
'Ad spend per SKU from marketing.ad_product_daily_spend over both dates inclusive, for the given platforms and '
'campaigns, or all when null. sku: the live SKU the ad product id matches in catalog.sku_aliases in any case, or '
'the lowercased id with is_live false when it matches none.';

-- intentional: authenticated gets no EXECUTE; the report is staff-only, enforced by its route.
REVOKE ALL ON FUNCTION catalog.product_ad_spend_between FROM PUBLIC, anon, authenticated, service_role;
GRANT EXECUTE ON FUNCTION catalog.product_ad_spend_between TO service_role;

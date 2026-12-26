-- intentional: PL/pgSQL with force_custom_plan, as Postgres 17 plans a SQL function's body without its dates.
-- Planner estimate for a twelve-month range: the default of 1000 steers joins on the result to nested loops.
-- value TWELVE_MONTH_LINES = 50000
CREATE FUNCTION catalog.product_profit_entries_between(
    placed_from timestamptz,
    placed_before timestamptz,
    spend_from date,
    spend_to date,
    only_payment_type text,
    include_absorbed_delivery_estimate boolean,
    only_skus text[],
    ad_platforms text[],
    ad_campaign_ids bigint[]
)
RETURNS TABLE (
    shopwired_order_line_id uuid,
    order_external_id integer,
    placed_at timestamptz,
    sku text,
    shopwired_product_id integer,
    title text,
    units integer,
    net_sales numeric,
    cost numeric,
    absorbed_delivery_estimate numeric,
    refunds numeric,
    ad_spend numeric
)
LANGUAGE plpgsql
STABLE
SECURITY DEFINER
ROWS {TWELVE_MONTH_LINES}
SET search_path = ''
SET plan_cache_mode = force_custom_plan
AS $fn$
#variable_conflict use_column
BEGIN
    RETURN QUERY
    WITH
    wanted_sku AS MATERIALIZED (
        SELECT coalesce(a.live_sku, w.sku) AS sku
        FROM unnest(only_skus) AS w(sku)
        LEFT JOIN catalog.sku_aliases a ON a.map_sku = w.sku
    ),
    line AS MATERIALIZED (
        SELECT
            l.shopwired_order_line_id,
            l.order_external_id,
            l.placed_at,
            l.sku,
            op.external_id AS shopwired_product_id,
            l.title,
            l.units,
            l.net_sales,
            l.cost,
            CASE WHEN include_absorbed_delivery_estimate THEN l.absorbed_delivery_estimate ELSE 0 END AS absorbed_delivery_estimate,
            l.refunds
        FROM catalog.product_profit_lines_between(placed_from, placed_before) l
        JOIN shopwired.order_products_resolved op ON op.id = l.shopwired_order_line_id
        WHERE (only_payment_type IS NULL OR l.payment_type = only_payment_type)
            AND (only_skus IS NULL OR l.sku IN (SELECT w.sku FROM wanted_sku w))
    ),
    sold_sku AS MATERIALIZED (
        SELECT DISTINCT ON (l.sku) l.sku, l.shopwired_product_id
        FROM line l
        ORDER BY l.sku, l.placed_at DESC, l.shopwired_order_line_id DESC
    ),
    sold_sku_key AS (
        SELECT DISTINCT ON (lower(s.sku)) lower(s.sku) AS sku_key, s.sku
        FROM sold_sku s
        ORDER BY lower(s.sku), s.sku
    ),
    spend AS MATERIALIZED (
        SELECT coalesce(o.sku, s.sku) AS sku, o.sku IS NOT NULL OR s.is_live AS is_known, sum(s.ad_spend) AS ad_spend
        FROM catalog.product_ad_spend_between(spend_from, spend_to, ad_platforms, ad_campaign_ids) s
        LEFT JOIN sold_sku_key o ON o.sku_key = lower(s.sku)
        GROUP BY 1, 2
    ),
    catalog_sku AS (
        SELECT DISTINCT ON (t.sku) t.sku, t.shopwired_product_id, t.title
        FROM (
            SELECT v.sku, v.product_external_id AS shopwired_product_id, v.variation_title AS title, 1 AS preference
            FROM catalog.product_variations_view v
            WHERE v.sku IS NOT NULL
            UNION ALL
            SELECT p.sku, p.external_id, p.title, 2
            FROM catalog.products_view p
            WHERE p.sku IS NOT NULL
        ) t
        ORDER BY t.sku, t.preference, t.shopwired_product_id
    )
    SELECT
        l.shopwired_order_line_id,
        l.order_external_id,
        l.placed_at,
        l.sku,
        l.shopwired_product_id,
        l.title,
        l.units,
        l.net_sales,
        l.cost,
        l.absorbed_delivery_estimate,
        l.refunds,
        0::numeric
    FROM line l
    UNION ALL
    SELECT
        NULL,
        NULL,
        NULL,
        s.sku,
        coalesce(o.shopwired_product_id, c.shopwired_product_id),
        c.title::text,
        0,
        0,
        0,
        0,
        0,
        s.ad_spend
    FROM spend s
    LEFT JOIN sold_sku o ON o.sku = s.sku
    LEFT JOIN catalog_sku c ON c.sku = s.sku
    WHERE NOT s.is_known
        OR ((only_skus IS NULL OR s.sku IN (SELECT w.sku FROM wanted_sku w)) AND (o.sku IS NOT NULL OR s.ad_spend > 0));
END
$fn$;

COMMENT ON FUNCTION catalog.product_profit_entries_between IS
'What the product profit reports add up: a row per catalog.product_profit_lines_between line, with no ad spend, '
'and a row per SKU of catalog.product_ad_spend_between, with only ad spend and a null shopwired_order_line_id. '
'A SKU''s spend goes to the product of its latest sale line, or to its product in the shop when it has no sale. '
'Spend matching no known SKU has a null shopwired_product_id. Null only_ and ad_ arguments filter nothing; '
'only_skus takes a renamed SKU as its live one and does not filter the spend matching no known SKU.';

-- intentional: authenticated gets no EXECUTE; the report is staff-only, enforced by its route.
REVOKE ALL ON FUNCTION catalog.product_profit_entries_between FROM PUBLIC, anon, authenticated, service_role;
GRANT EXECUTE ON FUNCTION catalog.product_profit_entries_between TO service_role;

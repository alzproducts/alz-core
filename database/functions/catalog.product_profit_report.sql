-- intentional: PL/pgSQL with force_custom_plan, as Postgres 17 plans a SQL function's body without its dates.
-- value SORT_BY_PROFIT = 'profit'
-- value SORT_BY_NET_SALES = 'net_sales'
-- value SORT_BY_UNITS = 'units'
-- value SORT_BY_MARGIN = 'margin_pct'
-- value SORT_BY_SKU = 'sku'
-- value ASCENDING = 'asc'
-- value DESCENDING = 'desc'
-- Joins a variation's product title to its option names.
-- value VARIATION_TITLE_SEPARATOR = ' - '
CREATE FUNCTION catalog.product_profit_report(
    placed_from timestamptz,
    placed_before timestamptz,
    spend_from date,
    spend_to date,
    only_payment_type text,
    include_absorbed_delivery_estimate boolean,
    only_skus text[],
    ad_platforms text[],
    ad_campaign_ids bigint[],
    sort_by text,
    sort_direction text,
    page_size bigint,
    page_offset bigint
)
RETURNS TABLE (
    sku_count bigint,
    total_orders bigint,
    total_units bigint,
    total_net_sales text,
    total_cost text,
    total_absorbed_delivery_estimate text,
    total_refunds text,
    total_ad_spend text,
    total_profit text,
    total_margin_pct text,
    total_lines_without_cost bigint,
    unattributed_ad_spend text,
    sku text,
    title text,
    orders bigint,
    units bigint,
    net_sales text,
    cost text,
    absorbed_delivery_estimate text,
    refunds text,
    ad_spend text,
    profit text,
    margin_pct text,
    lines_without_cost bigint
)
LANGUAGE plpgsql
STABLE
SECURITY DEFINER
SET search_path = ''
SET plan_cache_mode = force_custom_plan
AS $fn$
#variable_conflict use_column
BEGIN
    IF (sort_by IN ({SORT_BY_PROFIT}, {SORT_BY_NET_SALES}, {SORT_BY_UNITS}, {SORT_BY_MARGIN}, {SORT_BY_SKU}) AND sort_direction IN ({ASCENDING}, {DESCENDING})) IS NOT TRUE THEN
        RAISE EXCEPTION 'Unknown sort: % %', sort_by, sort_direction USING ERRCODE = 'invalid_parameter_value';
    END IF;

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
            l.title,
            l.units,
            l.net_sales,
            l.cost,
            CASE WHEN include_absorbed_delivery_estimate THEN l.absorbed_delivery_estimate ELSE 0 END AS absorbed_delivery_estimate,
            l.refunds
        FROM catalog.product_profit_lines_between(placed_from, placed_before) l
        WHERE (only_payment_type IS NULL OR l.payment_type = only_payment_type)
            AND (only_skus IS NULL OR l.sku IN (SELECT w.sku FROM wanted_sku w))
    ),
    per_sku AS MATERIALIZED (
        SELECT
            l.sku,
            (array_agg(l.title ORDER BY l.placed_at DESC, l.shopwired_order_line_id DESC))[1] AS title,
            count(DISTINCT l.order_external_id) AS orders,
            sum(l.units) AS units,
            round(sum(l.net_sales), 2) AS net_sales,
            round(coalesce(sum(l.cost), 0), 2) AS cost,
            round(coalesce(sum(l.absorbed_delivery_estimate), 0), 2) AS absorbed_delivery_estimate,
            round(coalesce(sum(l.refunds), 0), 2) AS refunds,
            count(*) FILTER (WHERE l.cost IS NULL) AS lines_without_cost
        FROM line l
        GROUP BY l.sku
    ),
    sold_sku AS (
        SELECT DISTINCT ON (lower(s.sku)) lower(s.sku) AS sku_key, s.sku
        FROM per_sku s
        ORDER BY lower(s.sku), s.sku
    ),
    spend AS MATERIALIZED (
        SELECT coalesce(o.sku, s.sku) AS sku, o.sku IS NOT NULL OR s.is_live AS is_known, sum(s.ad_spend) AS ad_spend
        FROM catalog.product_ad_spend_between(spend_from, spend_to, ad_platforms, ad_campaign_ids) s
        LEFT JOIN sold_sku o ON o.sku_key = lower(s.sku)
        GROUP BY 1, 2
    ),
    sku_spend AS (
        SELECT s.sku, s.ad_spend
        FROM spend s
        WHERE s.is_known AND (only_skus IS NULL OR s.sku IN (SELECT w.sku FROM wanted_sku w))
    ),
    catalog_title AS (
        SELECT DISTINCT ON (t.sku) t.sku, t.title
        FROM (
            SELECT v.sku, coalesce(p.title || {VARIATION_TITLE_SEPARATOR} || o.option_names, p.title) AS title, 1 AS preference
            FROM shopwired.product_variations v
            JOIN shopwired.products p ON p.id = v.product_id
            CROSS JOIN LATERAL (
                SELECT string_agg(e.option->>'value_name', ' ' ORDER BY e.position) AS option_names
                FROM jsonb_array_elements(v.options) WITH ORDINALITY AS e(option, position)
            ) o
            WHERE v.sku IS NOT NULL
            UNION ALL
            SELECT p.sku, p.title, 2
            FROM shopwired.products p
            WHERE p.sku IS NOT NULL
        ) t
        ORDER BY t.sku, t.preference
    ),
    sku_figures AS (
        SELECT
            coalesce(s.sku, a.sku) AS sku,
            coalesce(s.title, t.title) AS title,
            coalesce(s.orders, 0) AS orders,
            coalesce(s.units, 0) AS units,
            coalesce(s.net_sales, 0.00) AS net_sales,
            coalesce(s.cost, 0.00) AS cost,
            coalesce(s.absorbed_delivery_estimate, 0.00) AS absorbed_delivery_estimate,
            coalesce(s.refunds, 0.00) AS refunds,
            round(coalesce(a.ad_spend, 0), 2) AS ad_spend,
            coalesce(s.lines_without_cost, 0) AS lines_without_cost
        FROM per_sku s
        FULL JOIN sku_spend a ON a.sku = s.sku
        LEFT JOIN catalog_title t ON t.sku = a.sku
        WHERE s.sku IS NOT NULL OR a.ad_spend > 0
    ),
    sku_row AS MATERIALIZED (
        SELECT s.*, p.profit, round(p.profit * 100 / nullif(s.net_sales, 0), 2) AS margin_pct
        FROM sku_figures s
        CROSS JOIN LATERAL (SELECT s.net_sales - s.cost - s.absorbed_delivery_estimate - s.refunds - s.ad_spend AS profit) p
    ),
    positioned AS (
        SELECT
            s.*,
            row_number() OVER (ORDER BY
                CASE WHEN sort_direction = {ASCENDING} THEN v.sort_value END ASC NULLS LAST,
                CASE WHEN sort_direction = {DESCENDING} THEN v.sort_value END DESC NULLS LAST,
                CASE WHEN sort_by = {SORT_BY_SKU} AND sort_direction = {DESCENDING} THEN s.sku END DESC,
                s.sku ASC
            ) AS position
        FROM sku_row s
        CROSS JOIN LATERAL (
            SELECT CASE sort_by
                WHEN {SORT_BY_PROFIT} THEN s.profit
                WHEN {SORT_BY_NET_SALES} THEN s.net_sales
                WHEN {SORT_BY_UNITS} THEN s.units
                WHEN {SORT_BY_MARGIN} THEN s.margin_pct
            END AS sort_value
        ) v
    ),
    page AS (
        SELECT p.*
        FROM positioned p
        WHERE p.position > page_offset AND p.position <= page_offset + page_size
    ),
    summed AS (
        SELECT
            count(DISTINCT l.order_external_id) AS orders,
            coalesce(sum(l.units), 0) AS units,
            round(coalesce(sum(l.net_sales), 0), 2) AS net_sales,
            round(coalesce(sum(l.cost), 0), 2) AS cost,
            round(coalesce(sum(l.absorbed_delivery_estimate), 0), 2) AS absorbed_delivery_estimate,
            round(coalesce(sum(l.refunds), 0), 2) AS refunds,
            count(*) FILTER (WHERE l.cost IS NULL) AS lines_without_cost,
            (SELECT coalesce(sum(s.ad_spend), 0) FROM sku_row s) AS ad_spend
        FROM line l
    ),
    totals AS (
        SELECT t.*, p.profit, round(p.profit * 100 / nullif(t.net_sales, 0), 2) AS margin_pct
        FROM summed t
        CROSS JOIN LATERAL (SELECT t.net_sales - t.cost - t.absorbed_delivery_estimate - t.refunds - t.ad_spend AS profit) p
    )
    SELECT
        (SELECT count(*) FROM sku_row),
        t.orders,
        t.units,
        t.net_sales::text,
        t.cost::text,
        t.absorbed_delivery_estimate::text,
        t.refunds::text,
        t.ad_spend::text,
        t.profit::text,
        t.margin_pct::text,
        t.lines_without_cost,
        (SELECT round(coalesce(sum(s.ad_spend), 0), 2) FROM spend s WHERE NOT s.is_known)::text,
        p.sku,
        p.title,
        p.orders,
        p.units,
        p.net_sales::text,
        p.cost::text,
        p.absorbed_delivery_estimate::text,
        p.refunds::text,
        p.ad_spend::text,
        p.profit::text,
        p.margin_pct::text,
        p.lines_without_cost
    FROM totals t
    LEFT JOIN page p ON true
    ORDER BY p.position;
END
$fn$;

COMMENT ON FUNCTION catalog.product_profit_report IS
'One page of the product profit report: a row per SKU over catalog.product_profit_lines_between and '
'catalog.product_ad_spend_between, each row also holding the totals over every page. A page past the last is one '
'row of totals with a null sku. A SKU known to the shop with spend above zero and no sales has a row of its own; '
'spend matching no known SKU is unattributed_ad_spend, outside profit. Null only_ and ad_ arguments filter '
'nothing; only_skus takes a renamed SKU as its live one.';

-- intentional: authenticated gets no EXECUTE; the report is staff-only, enforced by its route.
REVOKE ALL ON FUNCTION catalog.product_profit_report FROM PUBLIC, anon, authenticated, service_role;
GRANT EXECUTE ON FUNCTION catalog.product_profit_report TO service_role;

-- intentional: PL/pgSQL with force_custom_plan, as Postgres 17 plans a SQL function's body without its dates.
-- intentional: catalog.product_profit_report adds up the same entries, so the two reports' totals agree.
-- value SORT_BY_PROFIT = 'profit'
-- value SORT_BY_NET_SALES = 'net_sales'
-- value SORT_BY_UNITS = 'units'
-- value SORT_BY_MARGIN = 'margin_pct'
-- value SORT_BY_SKU_COUNT = 'sku_count'
-- value ASCENDING = 'asc'
-- value DESCENDING = 'desc'
CREATE FUNCTION catalog.product_profit_report_by_product(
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
    product_count bigint,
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
    shopwired_product_id integer,
                title text,
                sku_count bigint,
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
    IF (sort_by IN ({SORT_BY_PROFIT}, {SORT_BY_NET_SALES}, {SORT_BY_UNITS}, {SORT_BY_MARGIN}, {SORT_BY_SKU_COUNT}) AND sort_direction IN ({ASCENDING}, {DESCENDING})) IS NOT TRUE THEN
        RAISE EXCEPTION 'Unknown sort: % %', sort_by, sort_direction USING ERRCODE = 'invalid_parameter_value';
    END IF;

    RETURN QUERY
    WITH
    entry AS MATERIALIZED (
        SELECT e.*
        FROM catalog.product_profit_entries_between(
            placed_from, placed_before, spend_from, spend_to, only_payment_type,
            include_absorbed_delivery_estimate, only_skus, ad_platforms, ad_campaign_ids
        ) e
    ),
    grouped AS (
        SELECT
    e.shopwired_product_id,
    coalesce(
        min(p.title),
        (array_agg(e.title ORDER BY e.placed_at DESC NULLS LAST, e.shopwired_order_line_id DESC))[1]
    ) AS title,
    count(DISTINCT e.sku) FILTER (WHERE e.shopwired_order_line_id IS NOT NULL) AS sku_count,
    count(DISTINCT e.order_external_id) AS orders,
        coalesce(sum(e.units), 0) AS units,
        round(coalesce(sum(e.net_sales), 0), 2) AS net_sales,
        round(coalesce(sum(e.cost), 0), 2) AS cost,
        round(coalesce(sum(e.absorbed_delivery_estimate), 0), 2) AS absorbed_delivery_estimate,
        round(coalesce(sum(e.refunds), 0), 2) AS refunds,
        count(*) FILTER (WHERE e.cost IS NULL) AS lines_without_cost,
                    round(sum(e.ad_spend), 2) AS ad_spend
FROM entry e
LEFT JOIN (
    -- intentional: grouped, as the view can repeat a product and a repeat would double the sums.
    SELECT v.external_id, min(v.title) AS title
    FROM catalog.products_view v
    GROUP BY v.external_id
) p ON p.external_id = e.shopwired_product_id
WHERE e.shopwired_product_id IS NOT NULL
GROUP BY e.shopwired_product_id
    ),
    report_row AS MATERIALIZED (
        SELECT g.*, p.profit, round(p.profit * 100 / nullif(g.net_sales, 0), 2) AS margin_pct
        FROM grouped g
        CROSS JOIN LATERAL (SELECT g.net_sales - g.cost - g.absorbed_delivery_estimate - g.refunds - g.ad_spend AS profit) p
    ),
    positioned AS (
        SELECT
            r.*,
            row_number() OVER (ORDER BY
                CASE WHEN sort_direction = {ASCENDING} THEN v.sort_value END ASC NULLS LAST,
                CASE WHEN sort_direction = {DESCENDING} THEN v.sort_value END DESC NULLS LAST,
                r.shopwired_product_id ASC
            ) AS position
        FROM report_row r
        CROSS JOIN LATERAL (SELECT CASE sort_by WHEN {SORT_BY_PROFIT} THEN r.profit WHEN {SORT_BY_NET_SALES} THEN r.net_sales WHEN {SORT_BY_UNITS} THEN r.units WHEN {SORT_BY_MARGIN} THEN r.margin_pct WHEN {SORT_BY_SKU_COUNT} THEN r.sku_count END AS sort_value) v
    ),
    page AS (
        SELECT p.*
        FROM positioned p
        WHERE p.position > page_offset AND p.position <= page_offset + page_size
    ),
    summed AS (
        SELECT
            count(DISTINCT e.order_external_id) AS orders,
        coalesce(sum(e.units), 0) AS units,
        round(coalesce(sum(e.net_sales), 0), 2) AS net_sales,
        round(coalesce(sum(e.cost), 0), 2) AS cost,
        round(coalesce(sum(e.absorbed_delivery_estimate), 0), 2) AS absorbed_delivery_estimate,
        round(coalesce(sum(e.refunds), 0), 2) AS refunds,
        count(*) FILTER (WHERE e.cost IS NULL) AS lines_without_cost,
            -- intentional: rounded per SKU, which has one spend entry, so it is the sum of the SKU report's rows.
            coalesce(sum(round(e.ad_spend, 2)), 0) AS ad_spend
        FROM entry e
        WHERE e.shopwired_product_id IS NOT NULL
    ),
    totals AS (
        SELECT t.*, p.profit, round(p.profit * 100 / nullif(t.net_sales, 0), 2) AS margin_pct
        FROM summed t
        CROSS JOIN LATERAL (SELECT t.net_sales - t.cost - t.absorbed_delivery_estimate - t.refunds - t.ad_spend AS profit) p
    )
    SELECT
        (SELECT count(*) FROM report_row),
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
        (SELECT round(coalesce(sum(e.ad_spend), 0), 2) FROM entry e WHERE e.shopwired_product_id IS NULL)::text,
        p.shopwired_product_id::integer,
                    p.title::text,
                    p.sku_count::bigint,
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

COMMENT ON FUNCTION catalog.product_profit_report_by_product IS
'One page of the product profit report by product: a row per ShopWired product over '
'catalog.product_profit_entries_between, each row also holding the totals over every page, which are those of '
'catalog.product_profit_report. A page past the last is one row of totals with a null shopwired_product_id. '
'title: the product''s title in the shop, or its latest sale line''s when it is gone. sku_count: SKUs sold, so 0 '
'for a product with only ad spend. ad_spend is rounded once per product, so rows can differ from the total, '
'which adds up rounded SKUs, by pennies.';

-- intentional: authenticated gets no EXECUTE; the report is staff-only, enforced by its route.
REVOKE ALL ON FUNCTION catalog.product_profit_report_by_product FROM PUBLIC, anon, authenticated, service_role;
GRANT EXECUTE ON FUNCTION catalog.product_profit_report_by_product TO service_role;

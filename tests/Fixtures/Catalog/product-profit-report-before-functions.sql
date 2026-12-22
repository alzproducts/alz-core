WITH
line_cost AS MATERIALIZED (
    SELECT shopwired_order_line_id, unit_cost, cost_source
    FROM catalog.order_line_costs_between(?::timestamptz, ?::timestamptz)
),
adjustment AS MATERIALIZED (
    SELECT shopwired_order_line_id, returned_units, refunds
    FROM catalog.product_profit_line_adjustments_between(?::timestamptz, ?::timestamptz)
),
spend AS MATERIALIZED (
    SELECT lower(product_item_id) AS sku_key, sum(cost) AS ad_spend
    FROM marketing.ad_product_daily_spend
    WHERE date BETWEEN ?::date AND ?::date
    GROUP BY lower(product_item_id)
),
matched AS MATERIALIZED (
    SELECT
        l.shopwired_order_line_id,
        l.order_external_id,
        l.placed_at,
        l.sku,
        l.title,
        k.quantity,
        CASE WHEN r.returned = 0 THEN l.net_sales ELSE l.net_sales * k.quantity / l.quantity END AS net_sales,
        c.unit_cost * k.quantity AS cost,
        CASE WHEN ?::boolean THEN l.absorbed_delivery_estimate ELSE 0 END AS absorbed_delivery_estimate,
        coalesce(a.refunds, 0) AS refunds
    FROM catalog.product_profit_sale_lines l
    LEFT JOIN line_cost c ON c.shopwired_order_line_id = l.shopwired_order_line_id
    LEFT JOIN adjustment a ON a.shopwired_order_line_id = l.shopwired_order_line_id
    CROSS JOIN LATERAL (SELECT coalesce(a.returned_units, 0) AS returned) r
    CROSS JOIN LATERAL (SELECT l.quantity - r.returned AS quantity) k
    WHERE l.placed_at >= ?::timestamptz AND l.placed_at < ?::timestamptz {filters}
),
per_sku AS (
    SELECT
        sku,
        (array_agg(title ORDER BY placed_at DESC, shopwired_order_line_id DESC))[1] AS title,
        count(DISTINCT order_external_id) AS orders,
        sum(quantity) AS units,
        round(sum(net_sales), 2) AS net_sales,
        round(coalesce(sum(cost), 0), 2) AS cost,
        round(coalesce(sum(absorbed_delivery_estimate), 0), 2) AS absorbed_delivery_estimate,
        round(coalesce(sum(refunds), 0), 2) AS refunds,
        count(*) FILTER (WHERE cost IS NULL) AS lines_without_cost
    FROM matched
    GROUP BY sku
),
known_sku AS (
    SELECT DISTINCT ON (lower(sku)) lower(sku) AS sku_key, sku, title
    FROM (
        SELECT sku, title, 0 AS preference FROM per_sku
        UNION ALL
        SELECT
            v.sku,
            coalesce(p.title || ' - ' || o.option_names, p.title),
            1
        FROM shopwired.product_variations v
        JOIN shopwired.products p ON p.id = v.product_id
        CROSS JOIN LATERAL (
            SELECT string_agg(e.option->>'value_name', ' ' ORDER BY e.position) AS option_names
            FROM jsonb_array_elements(v.options) WITH ORDINALITY AS e(option, position)
        ) o
        WHERE v.sku IS NOT NULL
        UNION ALL
        SELECT sku, title, 2 FROM shopwired.products WHERE sku IS NOT NULL
    ) k
    ORDER BY lower(sku), preference, sku
),
sku_spend AS (
    SELECT k.sku, k.title, s.ad_spend
    FROM spend s
    JOIN known_sku k ON k.sku_key = s.sku_key
    WHERE true {spend_filters}
),
unattributed AS (
    SELECT round(coalesce(sum(s.ad_spend), 0), 2) AS ad_spend
    FROM spend s
    WHERE NOT EXISTS (SELECT 1 FROM known_sku k WHERE k.sku_key = s.sku_key)
),
sku_figures AS (
    SELECT
        coalesce(s.sku, a.sku) AS sku,
        coalesce(s.title, a.title) AS title,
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
    WHERE s.sku IS NOT NULL OR a.ad_spend > 0
),
sku_row AS (
    SELECT s.*, p.profit, round(p.profit * 100 / nullif(s.net_sales, 0), 2) AS margin_pct
    FROM sku_figures s
    CROSS JOIN LATERAL (SELECT s.net_sales - s.cost - s.absorbed_delivery_estimate - s.refunds - s.ad_spend AS profit) p
),
page AS (
    SELECT *, row_number() OVER (ORDER BY {order}) AS position
    FROM sku_row
    ORDER BY {order}
    LIMIT ? OFFSET ?
),
summed AS (
    SELECT
        count(DISTINCT order_external_id) AS orders,
        coalesce(sum(quantity), 0) AS units,
        round(coalesce(sum(net_sales), 0), 2) AS net_sales,
        round(coalesce(sum(cost), 0), 2) AS cost,
        round(coalesce(sum(absorbed_delivery_estimate), 0), 2) AS absorbed_delivery_estimate,
        round(coalesce(sum(refunds), 0), 2) AS refunds,
        count(*) FILTER (WHERE cost IS NULL) AS lines_without_cost,
        (SELECT coalesce(sum(ad_spend), 0) FROM sku_row) AS ad_spend
    FROM matched
),
totals AS (
    SELECT t.*, p.profit, round(p.profit * 100 / nullif(t.net_sales, 0), 2) AS margin_pct
    FROM summed t
    CROSS JOIN LATERAL (SELECT t.net_sales - t.cost - t.absorbed_delivery_estimate - t.refunds - t.ad_spend AS profit) p
)
SELECT
    (SELECT count(*) FROM sku_row) AS sku_count,
    t.orders AS total_orders,
    t.units AS total_units,
    t.net_sales::text AS total_net_sales,
    t.cost::text AS total_cost,
    t.absorbed_delivery_estimate::text AS total_absorbed_delivery_estimate,
    t.refunds::text AS total_refunds,
    t.ad_spend::text AS total_ad_spend,
    t.profit::text AS total_profit,
    t.margin_pct::text AS total_margin_pct,
    t.lines_without_cost AS total_lines_without_cost,
    (SELECT ad_spend FROM unattributed)::text AS unattributed_ad_spend,
    p.sku,
    p.title,
    p.orders,
    p.units,
    p.net_sales::text AS net_sales,
    p.cost::text AS cost,
    p.absorbed_delivery_estimate::text AS absorbed_delivery_estimate,
    p.refunds::text AS refunds,
    p.ad_spend::text AS ad_spend,
    p.profit::text AS profit,
    p.margin_pct::text AS margin_pct,
    p.lines_without_cost
FROM totals t
LEFT JOIN page p ON true
ORDER BY p.position

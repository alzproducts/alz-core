-- intentional: PL/pgSQL with force_custom_plan, as Postgres 17 plans a SQL function's body without its dates.
-- Planner estimate for a twelve-month range: the default of 1000 steers joins on the result to nested loops.
-- value TWELVE_MONTH_LINES = 50000
CREATE FUNCTION catalog.product_profit_lines_between(placed_from timestamptz, placed_before timestamptz)
RETURNS TABLE (
    shopwired_order_line_id uuid,
    order_external_id integer,
    placed_at timestamptz,
    payment_type text,
    sku text,
    title text,
    units integer,
    net_sales numeric,
    cost numeric,
    absorbed_delivery_estimate numeric,
    refunds numeric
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
    line_cost AS MATERIALIZED (
        SELECT c.shopwired_order_line_id, c.unit_cost
        FROM catalog.order_line_costs_between(placed_from, placed_before) c
    ),
    adjustment AS MATERIALIZED (
        SELECT a.shopwired_order_line_id, a.returned_units, a.refunds
        FROM catalog.product_profit_line_adjustments_between(placed_from, placed_before) a
    ),
    live_sku AS MATERIALIZED (
        SELECT s.map_sku, s.live_sku
        FROM catalog.sku_aliases s
    )
    SELECT
        l.shopwired_order_line_id,
        l.order_external_id,
        l.placed_at,
        l.payment_type::text,
        coalesce(s.live_sku, l.sku)::text,
        l.title::text,
        k.units,
        CASE WHEN r.returned = 0 THEN l.net_sales ELSE l.net_sales * k.units / l.quantity END,
        c.unit_cost * k.units,
        l.absorbed_delivery_estimate,
        coalesce(a.refunds, 0)
    FROM catalog.product_profit_sale_lines l
    LEFT JOIN line_cost c ON c.shopwired_order_line_id = l.shopwired_order_line_id
    LEFT JOIN adjustment a ON a.shopwired_order_line_id = l.shopwired_order_line_id
    LEFT JOIN live_sku s ON s.map_sku = l.sku
    CROSS JOIN LATERAL (SELECT coalesce(a.returned_units, 0) AS returned) r
    CROSS JOIN LATERAL (SELECT l.quantity - r.returned AS units) k
    WHERE l.placed_at >= placed_from AND l.placed_at < placed_before;
END
$fn$;

COMMENT ON FUNCTION catalog.product_profit_lines_between IS
'One row per catalog.product_profit_sale_lines line placed in range, with what its profit is made of. sku: the '
'live SKU in catalog.sku_aliases, or the SKU sold when it has none. units, net_sales and cost leave out '
'returned units; cost is null when the line has none. refunds: net of VAT, off units that stand.';

-- intentional: authenticated gets no EXECUTE; the report is staff-only, enforced by its route.
REVOKE ALL ON FUNCTION catalog.product_profit_lines_between FROM PUBLIC, anon, authenticated, service_role;
GRANT EXECUTE ON FUNCTION catalog.product_profit_lines_between TO service_role;

-- Planner estimate for a twelve-month range: the default of 1000 steers joins on the result to nested loops.
-- value TWELVE_MONTH_ROWS = 50000
CREATE FUNCTION catalog.shopwired_linnworks_order_lines_between(placed_from timestamptz, placed_before timestamptz)
RETURNS TABLE (
    shopwired_order_line_id uuid,
    despatch_unit_cost numeric,
    stock_item_id text
)
LANGUAGE sql
STABLE
SECURITY DEFINER
ROWS {TWELVE_MONTH_ROWS}
SET search_path = ''
AS $fn$
SELECT c.shopwired_order_line_id, c.despatch_unit_cost, c.stock_item_id
FROM catalog.shopwired_linnworks_despatch_costs_between(placed_from, placed_before) c
$fn$;

REVOKE ALL ON FUNCTION catalog.shopwired_linnworks_order_lines_between FROM PUBLIC, anon, authenticated, service_role;
GRANT EXECUTE ON FUNCTION catalog.shopwired_linnworks_order_lines_between TO authenticated, service_role;

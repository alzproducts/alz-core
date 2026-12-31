-- intentional: MATERIALIZED fences the cost side, or the planner's one-row estimate for the link view picks a nested
-- loop that re-runs it per line.
CREATE VIEW catalog.product_profit_lines AS
WITH
cost AS MATERIALIZED (
    SELECT shopwired_order_line_id, unit_cost, cost_source
    FROM catalog.order_line_costs
)
SELECT
    s.shopwired_order_line_id,
    s.order_external_id,
    s.placed_at,
    s.sku,
    s.title,
    s.quantity,
    s.net_sales,
    c.unit_cost,
    c.cost_source,
    s.absorbed_delivery_estimate,
    s.payment_type
FROM catalog.product_profit_sale_lines s
LEFT JOIN cost c ON c.shopwired_order_line_id = s.shopwired_order_line_id;

COMMENT ON VIEW catalog.product_profit_lines IS
'One row per line of a catalog.orders_view order that is neither cancelled nor refunded, excluding the '
'Adhoc Shipping Charge SKUs 100324 and 1005688 and lines with no ShopWired product id. All money is net of '
'VAT. unit_cost and cost_source come from catalog.order_line_costs (NULL when the line has no cost). '
'absorbed_delivery_estimate: the order''s estimate split across its rows here by total, or by quantity when '
'the totals sum to zero.';

-- intentional: the catalog default privileges grant authenticated SELECT; the report is staff-only, enforced by its
-- route.
REVOKE ALL ON catalog.product_profit_lines FROM PUBLIC, anon, authenticated, service_role;
GRANT ALL ON catalog.product_profit_lines TO service_role;

-- intentional: placed_at and payment_type are per order, so partitioning on them changes no sum but lets filters on
-- them reach the line scan.
-- value EXCLUDED_ORDER_STATUSES = 'cancelled', 'refunded'
-- The Adhoc Shipping Charge products.
-- value SHIPPING_CHARGE_SKUS = '100324', '1005688'
CREATE VIEW catalog.product_profit_sale_lines AS
WITH
line AS (
    SELECT
        op.id,
        o.external_id AS order_external_id,
        o.placed_at,
        o.payment_type,
        o.absorbed_delivery_estimate AS order_absorbed_delivery_estimate,
        op.sku,
        op.title,
        op.quantity,
        op.total,
        sum(op.total) OVER order_rows AS order_total,
        sum(op.quantity) OVER order_rows AS order_quantity
    FROM catalog.orders_view o
    JOIN shopwired.order_products_resolved op ON op.order_external_id = o.external_id
    WHERE o.lifecycle_status NOT IN ({EXCLUDED_ORDER_STATUSES})
        AND op.sku NOT IN ({SHIPPING_CHARGE_SKUS})
        AND op.external_id IS NOT NULL
    WINDOW order_rows AS (PARTITION BY o.external_id, o.placed_at, o.payment_type)
)
SELECT
    l.id AS shopwired_order_line_id,
    l.order_external_id,
    l.placed_at,
    l.sku,
    l.title,
    l.quantity,
    l.total AS net_sales,
    CASE
        WHEN l.order_total <> 0 THEN l.order_absorbed_delivery_estimate * l.total / l.order_total
        ELSE l.order_absorbed_delivery_estimate * l.quantity / nullif(l.order_quantity, 0)
    END AS absorbed_delivery_estimate,
    l.payment_type
FROM line l;

COMMENT ON VIEW catalog.product_profit_sale_lines IS
'One row per line of a catalog.orders_view order that is neither cancelled nor refunded, excluding the '
'Adhoc Shipping Charge SKUs 100324 and 1005688 and lines with no ShopWired product id, with no cost. All '
'money is net of VAT. absorbed_delivery_estimate: the order''s estimate split across its rows here by '
'total, or by quantity when the totals sum to zero.';

-- intentional: the catalog default privileges grant authenticated SELECT; the report is staff-only, enforced by its
-- route.
REVOKE ALL ON catalog.product_profit_sale_lines FROM PUBLIC, anon, authenticated, service_role;
GRANT ALL ON catalog.product_profit_sale_lines TO service_role;

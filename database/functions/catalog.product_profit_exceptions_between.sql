-- intentional: no related-order row is read as no matching Linnworks order. The one other cause is two matched
-- orders both split from and merged into each other, which the related-orders function drops for costing too.
-- intentional: fallback_sku is the cost function's fallback: a SKU held by several stock items has none.
-- catalog.order_line_costs_between's cost_source for the custom product SKU, which is never costed.
-- value CUSTOM_PRODUCT_COST_SOURCE = 'custom_product'
-- Related-order link type of a Linnworks order the sale's walk reached but could not classify.
-- value UNCLASSIFIED_LINK_TYPE = 'unclassified'
-- value CUSTOM_PRODUCT = 'custom_product'
-- value NO_LINNWORKS_ORDER = 'no_linnworks_order'
-- value NO_MATCHING_LINE = 'no_matching_line'
-- value NO_COST = 'no_cost'
-- value UNCLASSIFIED_RELATED_ORDER = 'unclassified_related_order'
CREATE FUNCTION catalog.product_profit_exceptions_between(placed_from timestamptz, placed_before timestamptz)
RETURNS TABLE (
    shopwired_order_line_id uuid,
    order_external_id integer,
    placed_at timestamptz,
    payment_type text,
    sku text,
    title text,
    quantity integer,
    net_sales numeric,
    reasons text[]
)
LANGUAGE sql
STABLE
SECURITY DEFINER
SET search_path = ''
AS $fn$
WITH
line_cost AS MATERIALIZED (
    SELECT c.shopwired_order_line_id AS line_id, c.unit_cost, c.cost_source
    FROM catalog.order_line_costs_between(placed_from, placed_before) c
),
related_order AS MATERIALIZED (
    SELECT r.shopwired_order_external_id AS order_external_id, bool_or(r.link_type = {UNCLASSIFIED_LINK_TYPE}) AS has_unclassified
    FROM catalog.shopwired_linnworks_related_orders_between(placed_from, placed_before) r
    GROUP BY r.shopwired_order_external_id
),
matched_line AS MATERIALIZED (
    SELECT DISTINCT i.shopwired_order_line_id AS line_id
    FROM catalog.shopwired_linnworks_order_line_items_between(placed_from, placed_before) i
    WHERE i.linnworks_order_item_row_id IS NOT NULL
),
fallback_sku AS MATERIALIZED (
    SELECT si.item_number AS sku
    FROM linnworks.stock_items si
    WHERE si.item_number <> ''
    GROUP BY si.item_number
    HAVING count(DISTINCT lower(si.stock_item_id)) = 1
)
SELECT
    l.shopwired_order_line_id,
    l.order_external_id,
    l.placed_at,
    l.payment_type,
    l.sku,
    l.title,
    l.quantity,
    l.net_sales,
    array_remove(ARRAY[
        CASE
            WHEN c.unit_cost IS NOT NULL THEN NULL
            WHEN c.cost_source = {CUSTOM_PRODUCT_COST_SOURCE} THEN {CUSTOM_PRODUCT}
            WHEN r.order_external_id IS NULL THEN {NO_LINNWORKS_ORDER}
            WHEN m.line_id IS NULL AND f.sku IS NULL THEN {NO_MATCHING_LINE}
            ELSE {NO_COST}
        END,
        CASE WHEN r.has_unclassified THEN {UNCLASSIFIED_RELATED_ORDER} END
    ], NULL)
FROM catalog.product_profit_sale_lines l
LEFT JOIN line_cost c ON c.line_id = l.shopwired_order_line_id
LEFT JOIN related_order r ON r.order_external_id = l.order_external_id
LEFT JOIN matched_line m ON m.line_id = l.shopwired_order_line_id
LEFT JOIN fallback_sku f ON f.sku = l.sku
WHERE l.placed_at >= placed_from AND l.placed_at < placed_before
    AND (c.unit_cost IS NULL OR r.has_unclassified)
$fn$;

COMMENT ON FUNCTION catalog.product_profit_exceptions_between IS
'One row per catalog.product_profit_sale_lines line placed in range that has no cost in '
'catalog.order_line_costs_between or whose sale has an unclassified related Linnworks order. quantity and '
'net_sales are as sold, before returns. reasons: one of custom_product (never costed), no_linnworks_order (no '
'Linnworks order matches the sale), no_matching_line (no Linnworks line matches the SKU and no single stock '
'item has it as item number) or no_cost (a line or stock item matches but has no despatch or default supplier '
'cost) when the line has no cost, then unclassified_related_order when such an order was reached.';

-- intentional: authenticated gets no EXECUTE; the report is admin-only, enforced by its route.
REVOKE ALL ON FUNCTION catalog.product_profit_exceptions_between FROM PUBLIC, anon, authenticated, service_role;
GRANT EXECUTE ON FUNCTION catalog.product_profit_exceptions_between TO service_role;

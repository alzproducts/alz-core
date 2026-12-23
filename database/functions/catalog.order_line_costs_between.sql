-- The only currency a default supplier price is used in; a blank supplier currency means it too.
-- value SUPPLIER_COST_CURRENCY = 'GBP'
-- The made-to-order product, sold at any price and never costed.
-- value CUSTOM_PRODUCT_SKU = '1005684'
-- value SOURCE_CUSTOM_PRODUCT = 'custom_product'
-- value SOURCE_DESPATCH = 'linnworks_despatch'
-- value SOURCE_DESPATCH_AND_SUPPLIER = 'linnworks_despatch_and_default_supplier'
-- value SOURCE_SUPPLIER = 'default_supplier'
-- Planner estimate for a twelve-month range: the default of 1000 steers joins on the result to nested loops.
-- value TWELVE_MONTH_ROWS = 50000
CREATE FUNCTION catalog.order_line_costs_between(placed_from timestamptz, placed_before timestamptz)
RETURNS TABLE (
    shopwired_order_line_id uuid,
    unit_cost numeric,
    cost_source text
)
LANGUAGE sql
STABLE
SECURITY DEFINER
ROWS {TWELVE_MONTH_ROWS}
SET search_path = ''
AS $fn$
WITH
line AS (
    SELECT op.id, op.sku
    FROM shopwired.orders o
    JOIN shopwired.order_products_resolved op ON op.order_id = o.id
    WHERE o.order_placed_at >= placed_from AND o.order_placed_at < placed_before
),
default_supplier_cost AS (
    SELECT DISTINCT ON (lower(stock_item_id))
        lower(stock_item_id) AS stock_item_id,
        CASE
            WHEN purchase_price > 0 AND coalesce(nullif(supplier_currency, ''), {SUPPLIER_COST_CURRENCY}) = {SUPPLIER_COST_CURRENCY}
                THEN purchase_price
        END AS unit_cost
    FROM linnworks.stock_item_suppliers
    WHERE is_default
    ORDER BY lower(stock_item_id), supplier_id, updated_at DESC, id
),
sku_stock_item AS (
    SELECT item_number, min(lower(stock_item_id)) AS stock_item_id
    FROM linnworks.stock_items
    WHERE item_number <> ''
    GROUP BY item_number
    HAVING count(DISTINCT lower(stock_item_id)) = 1
),
costed AS (
    SELECT
        l.*,
        CASE WHEN l.sku <> {CUSTOM_PRODUCT_SKU} THEN lk.despatch_unit_cost END AS despatch_cost,
        CASE WHEN l.sku <> {CUSTOM_PRODUCT_SKU} THEN lk.part_supplier_unit_cost END AS part_supplier_cost,
        CASE WHEN l.sku <> {CUSTOM_PRODUCT_SKU} THEN coalesce(linked.unit_cost, by_sku.unit_cost) END AS supplier_cost
    FROM line l
    LEFT JOIN catalog.shopwired_linnworks_despatch_costs_between(placed_from, placed_before) lk
        ON lk.shopwired_order_line_id = l.id
    LEFT JOIN default_supplier_cost linked ON linked.stock_item_id = lk.stock_item_id
    LEFT JOIN sku_stock_item ssi ON lk.stock_item_id IS NULL AND ssi.item_number = l.sku
    LEFT JOIN default_supplier_cost by_sku ON by_sku.stock_item_id = ssi.stock_item_id
)
SELECT
    id AS shopwired_order_line_id,
    coalesce(despatch_cost, part_supplier_cost, supplier_cost) AS unit_cost,
    CASE
        WHEN sku = {CUSTOM_PRODUCT_SKU} THEN {SOURCE_CUSTOM_PRODUCT}
        WHEN despatch_cost IS NOT NULL THEN {SOURCE_DESPATCH}
        WHEN part_supplier_cost IS NOT NULL THEN {SOURCE_DESPATCH_AND_SUPPLIER}
        WHEN supplier_cost IS NOT NULL THEN {SOURCE_SUPPLIER}
    END AS cost_source
FROM costed
$fn$;

REVOKE ALL ON FUNCTION catalog.order_line_costs_between FROM PUBLIC, anon, authenticated, service_role;
GRANT EXECUTE ON FUNCTION catalog.order_line_costs_between TO authenticated, service_role;

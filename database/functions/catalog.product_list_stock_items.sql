-- intentional: the product list fingerprint hashes the JSON text, so key order is part of the contract and every
-- pick is ordered by a unique key.
CREATE FUNCTION catalog.product_list_stock_items(skus text[])
RETURNS TABLE (sku text, stock_item json)
LANGUAGE sql
STABLE
SECURITY DEFINER
SET search_path = ''
AS $fn$
WITH item AS MATERIALIZED (
    SELECT DISTINCT ON (i.item_number)
        i.item_number, i.stock_item_id, i.barcode, i.minimum_level, i.weight, i.weight_unit, i.height,
        i.width, i.depth, i.is_composite, i.category_name, i.quantity, i.available, i.in_order, i.due, i.jit
    FROM linnworks.stock_items i
    WHERE i.item_number = ANY (skus)
    ORDER BY i.item_number, i.id
)
SELECT
    si.item_number,
    json_build_object(
        'barcode', si.barcode,
        'minimum_level', si.minimum_level,
        'weight', si.weight,
        'weight_unit', si.weight_unit,
        'height', si.height,
        'width', si.width,
        'depth', si.depth,
        'is_composite', si.is_composite,
        'category_name', si.category_name,
        'quantity', si.quantity,
        'available', si.available,
        'in_order', si.in_order,
        'due', si.due,
        'jit', si.jit,
        'default_supplier', sp.supplier
    )
FROM item si
LEFT JOIN (
    SELECT DISTINCT ON (ss.stock_item_id)
        ss.stock_item_id,
        json_build_object(
            'supplier_name', ss.supplier_name,
            'purchase_price', ss.purchase_price,
            'is_default', ss.is_default,
            'code', ss.code,
            'supplier_barcode', ss.supplier_barcode,
            'lead_time', ss.lead_time,
            'supplier_min_order_qty', ss.supplier_min_order_qty,
            'supplier_pack_size', ss.supplier_pack_size,
            'min_price', ss.min_price,
            'max_price', ss.max_price,
            'average_price', ss.average_price,
            'average_lead_time', ss.average_lead_time
        ) AS supplier
    FROM linnworks.stock_item_suppliers ss
    WHERE ss.is_default AND ss.stock_item_id IN (SELECT item.stock_item_id FROM item)
    ORDER BY ss.stock_item_id, ss.id
) sp ON sp.stock_item_id = si.stock_item_id
$fn$;

REVOKE ALL ON FUNCTION catalog.product_list_stock_items FROM PUBLIC, anon, authenticated, service_role;
GRANT EXECUTE ON FUNCTION catalog.product_list_stock_items TO service_role;

-- intentional: the product list fingerprint hashes the JSON text, so key order is part of the contract and the
-- aggregate is ordered by a unique key.
CREATE FUNCTION catalog.product_list_variations(product_ids uuid[])
RETURNS TABLE (product_id uuid, variations json)
LANGUAGE sql
STABLE
SECURITY DEFINER
SET search_path = ''
AS $fn$
WITH variation AS MATERIALIZED (
    SELECT
        pv.product_id, pv.external_id, pv.sku, pv.gtin, pv.price, pv.cost_price, pv.sale_price,
        pv.effective_price, pv.is_on_sale, pv.profit_margin, pv.available_stock, pv.physical_stock,
        pv.weight, pv.mpn, pv.image_index, pv.options, pv.created_at, pv.updated_at, pv.popularity_rank,
        pv.popularity_max, pv.stock_value
    FROM catalog.product_variations_view pv
    WHERE pv.product_id = ANY (product_ids)
)
SELECT
    v.product_id,
    json_agg(
        json_build_object(
            'external_id', v.external_id,
            'sku', v.sku,
            'gtin', v.gtin,
            'price', v.price,
            'cost_price', v.cost_price,
            'sale_price', v.sale_price,
            'rrp', e.rrp,
            'effective_price', v.effective_price,
            'is_on_sale', v.is_on_sale,
            'profit_margin', v.profit_margin,
            'available_stock', v.available_stock,
            'physical_stock', v.physical_stock,
            'weight', v.weight,
            'mpn', v.mpn,
            'image_index', v.image_index,
            'options', v.options,
            'created_at', v.created_at,
            'updated_at', v.updated_at,
            'popularity_rank', v.popularity_rank,
            'popularity_max', v.popularity_max,
            'stock_value', v.stock_value,
            'stock_item', s.stock_item
        )
        ORDER BY v.external_id
    )
FROM variation v
LEFT JOIN catalog.product_extra_data e ON e.sku = v.sku
LEFT JOIN catalog.product_list_stock_items(
    ARRAY(SELECT variation.sku FROM variation WHERE variation.sku IS NOT NULL)
) s ON s.sku = v.sku
GROUP BY v.product_id
$fn$;

REVOKE ALL ON FUNCTION catalog.product_list_variations FROM PUBLIC, anon, authenticated, service_role;
GRANT EXECUTE ON FUNCTION catalog.product_list_variations TO service_role;

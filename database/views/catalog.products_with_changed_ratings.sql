CREATE VIEW catalog.products_with_changed_ratings AS
SELECT
    product_skus.product_id,
    ROUND(SUM(r.average_rating * r.num_ratings) / NULLIF(SUM(r.num_ratings), 0), 4) as new_average,
    COALESCE(SUM(r.num_ratings), 0)::int as new_count
FROM (
    SELECT external_id as product_id, sku
    FROM shopwired.products
    WHERE sku IS NOT NULL AND sku != ''
    UNION ALL
    SELECT product_external_id as product_id, sku
    FROM shopwired.product_variations
    WHERE sku IS NOT NULL AND sku != ''
) product_skus
LEFT JOIN reviews_io.product_ratings r ON r.sku = product_skus.sku
JOIN shopwired.products p ON p.external_id = product_skus.product_id
GROUP BY product_skus.product_id, p.custom_fields
HAVING
    COALESCE(ROUND(SUM(r.average_rating * r.num_ratings) / NULLIF(SUM(r.num_ratings), 0), 4), 0)
    != COALESCE((p.custom_fields->>'average_rating')::numeric, 0)
    OR COALESCE(SUM(r.num_ratings), 0) != COALESCE((p.custom_fields->>'num_ratings')::int, 0);

REVOKE ALL ON catalog.products_with_changed_ratings FROM PUBLIC, anon, authenticated, service_role;
GRANT ALL ON catalog.products_with_changed_ratings TO service_role;
GRANT SELECT, INSERT, UPDATE, DELETE ON catalog.products_with_changed_ratings TO authenticated;

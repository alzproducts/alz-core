CREATE VIEW catalog.sku_aliases AS
WITH RECURSIVE chain(live_sku, map_sku) AS (
    SELECT v.sku::varchar, v.sku::varchar
    FROM shopwired.product_variations v
    WHERE v.sku IS NOT NULL

    UNION

    SELECT p.sku::varchar, p.sku::varchar
    FROM shopwired.products p
    WHERE p.sku IS NOT NULL

    UNION

    SELECT c.live_sku, sc.old_sku
    FROM chain c
    JOIN operations.sku_changes sc
        ON sc.new_sku = c.map_sku
        AND sc.completed_at IS NOT NULL
)
SELECT DISTINCT ON (map_sku) live_sku, map_sku
FROM chain
ORDER BY map_sku,
         CASE WHEN live_sku = map_sku THEN 0 ELSE 1 END,
         live_sku;

REVOKE ALL ON catalog.sku_aliases FROM PUBLIC, anon, authenticated, service_role;
GRANT ALL ON catalog.sku_aliases TO service_role;
GRANT SELECT, INSERT, UPDATE, DELETE ON catalog.sku_aliases TO authenticated;

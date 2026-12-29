-- ShopWired filter group id.
-- value RATING_FILTER = '15'
-- Lowest weighted average for each filter value.
-- value FOUR_AND_A_HALF_STARS = 4.5
-- value FOUR_STARS = 4.0
CREATE VIEW catalog.products_with_changed_rating_filters AS
WITH product_averages AS (
    SELECT
        product_skus.product_id,
        ROUND(
            SUM(r.average_rating * r.num_ratings)
            / NULLIF(SUM(r.num_ratings), 0),
            4
        ) AS weighted_average
    FROM (
        SELECT external_id AS product_id, sku
        FROM shopwired.products
        WHERE sku IS NOT NULL AND sku != ''
        UNION ALL
        SELECT product_external_id AS product_id, sku
        FROM shopwired.product_variations
        WHERE sku IS NOT NULL AND sku != ''
    ) product_skus
    LEFT JOIN reviews_io.product_ratings r ON r.sku = product_skus.sku
    GROUP BY product_skus.product_id
),
with_desired AS (
    SELECT
        pa.product_id,
        p.filters,
        CASE
            WHEN pa.weighted_average >= {FOUR_AND_A_HALF_STARS} THEN ARRAY['4', '4.5']
            WHEN pa.weighted_average >= {FOUR_STARS} THEN ARRAY['4']
            ELSE ARRAY[]::text[]
        END AS desired_filter_values
    FROM product_averages pa
    JOIN shopwired.products p ON p.external_id = pa.product_id
)
SELECT
    product_id,
    desired_filter_values
FROM with_desired
WHERE COALESCE(filters->{RATING_FILTER}, '[]'::jsonb)
      IS DISTINCT FROM to_jsonb(desired_filter_values);

REVOKE ALL ON catalog.products_with_changed_rating_filters FROM PUBLIC, anon, authenticated, service_role;
GRANT ALL ON catalog.products_with_changed_rating_filters TO service_role;
GRANT SELECT, INSERT, UPDATE, DELETE ON catalog.products_with_changed_rating_filters TO authenticated;

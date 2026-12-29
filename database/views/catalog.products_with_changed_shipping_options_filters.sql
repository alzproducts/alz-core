-- ShopWired filter group id.
-- value SHIPPING_OPTIONS_FILTER = '25'
CREATE VIEW catalog.products_with_changed_shipping_options_filters AS
WITH product_stock_state AS (
    SELECT
        p.external_id AS product_id,
        COALESCE(p.filters->{SHIPPING_OPTIONS_FILTER}, '[]'::jsonb) AS slot25,
        (
            (p.stock IS NOT NULL AND p.stock > 0)
            OR EXISTS (
                SELECT 1 FROM shopwired.product_variations v
                WHERE v.product_external_id = p.external_id
                  AND v.stock > 0
            )
        ) AS is_in_stock
    FROM shopwired.products p
),
desired AS (
    SELECT
        pss.product_id,
        pss.slot25,
        CASE
            WHEN pss.is_in_stock THEN '["Next Day Delivery Available"]'::jsonb
            ELSE '[]'::jsonb
        END AS desired_filter_values
    FROM product_stock_state pss
),
diff AS (
    SELECT
        product_id,
        COALESCE(
            (
                SELECT jsonb_agg(value ORDER BY value)
                FROM jsonb_array_elements_text(slot25) AS value
            ),
            '[]'::jsonb
        ) AS current_sorted,
        desired_filter_values
    FROM desired
)
SELECT product_id, desired_filter_values
FROM diff
WHERE current_sorted IS DISTINCT FROM desired_filter_values;

REVOKE ALL ON catalog.products_with_changed_shipping_options_filters FROM PUBLIC, anon, authenticated, service_role;
GRANT ALL ON catalog.products_with_changed_shipping_options_filters TO service_role;
GRANT SELECT, INSERT, UPDATE, DELETE ON catalog.products_with_changed_shipping_options_filters TO authenticated;

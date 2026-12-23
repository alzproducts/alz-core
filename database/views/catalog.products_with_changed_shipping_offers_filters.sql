-- ShopWired filter group id.
-- value SHIPPING_OFFERS_FILTER = '20'
CREATE VIEW catalog.products_with_changed_shipping_offers_filters AS
WITH desired AS (
    SELECT
        p.external_id AS product_id,
        COALESCE(p.filters->{SHIPPING_OFFERS_FILTER}, '[]'::jsonb) AS slot20,
        CASE
            WHEN p.custom_fields->>'free_delivery' = 'Standard'
                THEN '["Free Standard Delivery"]'::jsonb
            WHEN p.custom_fields->>'free_delivery' = 'Express'
                THEN '["Free Express Delivery"]'::jsonb
            ELSE '[]'::jsonb
        END AS desired_filter_values
    FROM shopwired.products p
),
diff AS (
    SELECT
        product_id,
        COALESCE(
            (
                SELECT jsonb_agg(value ORDER BY value)
                FROM jsonb_array_elements_text(slot20) AS value
            ),
            '[]'::jsonb
        ) AS current_sorted,
        desired_filter_values
    FROM desired
)
SELECT product_id, desired_filter_values
FROM diff
WHERE current_sorted IS DISTINCT FROM desired_filter_values;

REVOKE ALL ON catalog.products_with_changed_shipping_offers_filters FROM PUBLIC, anon, authenticated, service_role;
GRANT ALL ON catalog.products_with_changed_shipping_offers_filters TO service_role;
GRANT SELECT, INSERT, UPDATE, DELETE ON catalog.products_with_changed_shipping_offers_filters TO authenticated;

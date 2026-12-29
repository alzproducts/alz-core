-- ShopWired filter group id.
-- value AVAILABILITY_FILTER = '11'
-- value AVAILABLE_FILTER_VALUE = 'Available'
-- Product custom field; any text in it marks the product discontinued.
-- value DISCONTINUED_FIELD = 'discontinued'
-- Product custom field; a Unix timestamp. The preorder is active while its date is later than today.
-- value PREORDER_DATE_FIELD = 'preorder_date'
-- value TIME_ZONE = 'Europe/London'
CREATE VIEW catalog.products_with_changed_availability_filters AS
WITH product_state AS (
    SELECT
        p.external_id AS product_id,
        COALESCE(p.filters->{AVAILABILITY_FILTER}, '[]'::jsonb) AS current_filter_values,
        (
            COALESCE(p.stock, 0) > 0
            OR EXISTS (
                SELECT 1 FROM catalog.product_variations_view v
                WHERE v.product_external_id = p.external_id
                  AND v.stock > 0
            )
        ) AS is_in_stock,
        COALESCE(p.custom_fields->>{DISCONTINUED_FIELD}, '') <> '' AS is_discontinued,
        CASE
            WHEN jsonb_typeof(p.custom_fields->{PREORDER_DATE_FIELD}) = 'number' THEN
                (to_timestamp((p.custom_fields->>{PREORDER_DATE_FIELD})::double precision) AT TIME ZONE {TIME_ZONE})::date
                    > (now() AT TIME ZONE {TIME_ZONE})::date
            ELSE false
        END AS has_active_preorder
    FROM shopwired.products p
),
desired AS (
    SELECT
        product_id,
        current_filter_values,
        CASE
            WHEN is_in_stock OR NOT (has_active_preorder OR is_discontinued)
                THEN jsonb_build_array({AVAILABLE_FILTER_VALUE}::text)
            ELSE '[]'::jsonb
        END AS desired_filter_values
    FROM product_state
)
SELECT product_id, desired_filter_values
FROM desired
WHERE current_filter_values IS DISTINCT FROM desired_filter_values;

REVOKE ALL ON catalog.products_with_changed_availability_filters FROM PUBLIC, anon, authenticated, service_role;
GRANT ALL ON catalog.products_with_changed_availability_filters TO service_role;
GRANT SELECT, INSERT, UPDATE, DELETE ON catalog.products_with_changed_availability_filters TO authenticated;

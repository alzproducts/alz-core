-- ShopWired filter group id.
-- value VAT_RELIEF_FILTER = '2'
CREATE VIEW catalog.products_with_changed_vat_relief_filters AS
WITH with_desired AS (
    SELECT
        p.external_id AS product_id,
        p.filters,
        CASE
            WHEN p.vat_relief THEN ARRAY['Yes']
            ELSE ARRAY[]::text[]
        END AS desired_filter_values
    FROM shopwired.products p
    WHERE p.vat_relief IS NOT NULL
)
SELECT
    product_id,
    desired_filter_values
FROM with_desired
WHERE COALESCE(filters->{VAT_RELIEF_FILTER}, '[]'::jsonb)
      IS DISTINCT FROM to_jsonb(desired_filter_values);

REVOKE ALL ON catalog.products_with_changed_vat_relief_filters FROM PUBLIC, anon, authenticated, service_role;
GRANT ALL ON catalog.products_with_changed_vat_relief_filters TO service_role;
GRANT SELECT, INSERT, UPDATE, DELETE ON catalog.products_with_changed_vat_relief_filters TO authenticated;

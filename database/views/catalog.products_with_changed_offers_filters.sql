-- ShopWired filter group id.
-- value OFFERS_FILTER = '14'
-- value ON_SALE_VALUE = 'On Sale'
-- ON_SALE_VALUE in lower case: a stored value matches in any case.
-- value ON_SALE_LOWERCASE = 'on sale'
CREATE VIEW catalog.products_with_changed_offers_filters AS

WITH product_sale_state AS (
    SELECT
        p.external_id AS product_id,
        COALESCE(p.filters->{OFFERS_FILTER}, '[]'::jsonb) AS slot14,
        (
            (p.sale_price IS NOT NULL AND p.sale_price > 0 AND p.sale_price < p.price)
            OR EXISTS (
                SELECT 1
                FROM catalog.product_variations_view pv
                WHERE pv.product_id = p.id
                  AND pv.is_on_sale
            )
        ) AS is_on_sale
    FROM shopwired.products p
),

diff AS (
    SELECT
        pss.product_id,
        COALESCE(
            (
                SELECT jsonb_agg(value ORDER BY value)
                FROM jsonb_array_elements_text(pss.slot14) AS value
            ),
            '[]'::jsonb
        ) AS current_sorted,
        COALESCE(
            (
                SELECT jsonb_agg(value ORDER BY value)
                FROM (
                    SELECT value
                    FROM jsonb_array_elements_text(pss.slot14) AS value
                    WHERE LOWER(value) <> {ON_SALE_LOWERCASE}
                    UNION ALL
                    SELECT {ON_SALE_VALUE} WHERE pss.is_on_sale
                ) AS combined(value)
            ),
            '[]'::jsonb
        ) AS desired_filter_values
    FROM product_sale_state pss
)
SELECT product_id, desired_filter_values
FROM diff
WHERE current_sorted IS DISTINCT FROM desired_filter_values;

REVOKE ALL ON catalog.products_with_changed_offers_filters FROM PUBLIC, anon, authenticated, service_role;
GRANT ALL ON catalog.products_with_changed_offers_filters TO service_role;
GRANT SELECT, INSERT, UPDATE, DELETE ON catalog.products_with_changed_offers_filters TO authenticated;

-- intentional: no sync-status join and no eligibility filter; the builder decides skips.
CREATE VIEW quickbooks.order_sync_source AS
SELECT
    o.reference,
    o.external_id,
    o.order_placed_at,
    o.lifecycle_status,
    o.payment_method_raw,
    o.billing_name,
    o.billing_company,
    o.billing_address_line1,
    o.billing_address_line2,
    o.billing_address_line3,
    o.billing_city,
    o.billing_postcode,
    o.billing_country,
    o.billing_email,
    o.billing_telephone,
    o.delivery_name,
    o.delivery_company,
    o.delivery_address_line1,
    o.delivery_address_line2,
    o.delivery_address_line3,
    o.delivery_city,
    o.delivery_postcode,
    o.delivery_country,
    o.shipping_method,
    o.shipping_total_net::text AS shipping_total_net,
    o.shipping_vat_rate::text AS shipping_vat_rate,
    o.comments,
    o.transaction_id,
    COALESCE(
        (
            SELECT jsonb_agg(
                jsonb_build_object(
                    'sku', p.sku,
                    'title', p.title,
                    'quantity', p.quantity,
                    'price', p.price::text,
                    'price_vat', p.price_vat::text,
                    'vat_rate', p.vat_rate::text
                )
                -- intentional: variations of one product share external_id, so the tie-break keeps the order deterministic
                ORDER BY p.external_id, p.variation_hash NULLS FIRST, p.id
            )
            FROM shopwired.order_products_resolved p
            WHERE p.order_external_id = o.external_id
        ),
        '[]'::jsonb
    ) AS lines
FROM shopwired.orders_deduplicated o;

-- intentional: service_role bypasses RLS, so only the REVOKE keeps accounting state out of the Data API.
REVOKE ALL ON quickbooks.order_sync_source FROM PUBLIC, anon, authenticated, service_role;

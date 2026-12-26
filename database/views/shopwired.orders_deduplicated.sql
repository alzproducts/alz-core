-- A reference's order in one of these statuses is kept only when it has no other.
-- value SUPERSEDED_ORDER_STATUSES = 'cancelled', 'refunded'
CREATE VIEW shopwired.orders_deduplicated AS
SELECT DISTINCT ON (reference)
    id, external_id, reference, total, sub_total_net, shipping_total_net, status_id, status_name, status_type,
    lifecycle_status, customer_id, customer_type, customer_date_of_birth, customer_device_info, billing_name,
    billing_email, billing_telephone, billing_company, billing_address_line1, billing_address_line2,
    billing_address_line3, billing_city, billing_province, billing_state, billing_postcode, billing_country,
    delivery_name, delivery_email, delivery_telephone, delivery_company, delivery_address_line1,
    delivery_address_line2, delivery_address_line3, delivery_city, delivery_province, delivery_state,
    delivery_postcode, delivery_country, shipping_method, shipping_charge_net, shipping_vat_rate, payment_method,
    marketing, has_vat_relief, comments, custom_fields, order_placed_at, created_at, updated_at, status_sort_order,
    is_archived, is_anonymized, shipping_id, original_shipping_total_net, tracking_url, invoice_url,
    transaction_id, delivery_date, package_weight, tax_value, line_item_vat_calculation, billing_country_id,
    delivery_country_id, pre_order_status, customer_reference_number, payment_method_raw
FROM shopwired.orders
ORDER BY reference,
         CASE WHEN lifecycle_status IN ({SUPERSEDED_ORDER_STATUSES}) THEN 1 ELSE 0 END,
         external_id DESC;

REVOKE ALL ON shopwired.orders_deduplicated FROM PUBLIC, anon, authenticated, service_role;
GRANT ALL ON shopwired.orders_deduplicated TO service_role;
GRANT SELECT, INSERT, UPDATE, DELETE ON shopwired.orders_deduplicated TO authenticated;

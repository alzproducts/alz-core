-- Runs vat-replay.sql against hand-computed fixture orders inside one rolled-back transaction. Local database only.
-- psql -X -v ON_ERROR_STOP=1 -At -f database/reports/vat-replay-fixture.sql | jq -e -f database/reports/vat-replay-fixture-expected.jq
\set QUIET on
\set ON_ERROR_STOP on
SELECT :'HOST' IN ('127.0.0.1', 'localhost', '::1') AS fixture_local_host \gset
\if :fixture_local_host
\else
    DO $$ BEGIN RAISE EXCEPTION 'vat-replay-fixture.sql runs on local Supabase only'; END $$;
\endif
\set sql_sha256 0000000000000000000000000000000000000000000000000000000000000000
BEGIN;

DELETE FROM shopwired.order_refunds;
DELETE FROM shopwired.order_discounts;
DELETE FROM shopwired.order_admin_comments;
DELETE FROM shopwired.order_products;
DELETE FROM shopwired.orders;

INSERT INTO shopwired.orders (
    external_id, reference, total, sub_total_net, shipping_total_net, original_shipping_total_net, shipping_vat_rate, tax_value,
    lifecycle_status, delivery_country, line_item_vat_calculation,
    status_name, status_type, customer_id, customer_type,
    billing_name, billing_email, billing_address_line1, billing_city, billing_postcode, billing_country,
    delivery_name, delivery_email, delivery_address_line1, delivery_city, delivery_postcode,
    payment_method, order_placed_at, created_at, updated_at
)
SELECT v.external_id, v.reference, 0, v.sub_total_net, v.shipping_total_net, v.original_shipping_total_net, v.shipping_vat_rate, v.tax_value,
    v.lifecycle_status, v.delivery_country, true,
    'Fixture', 'fixture', 1, 1,
    'Fixture', 'fixture@example.test', 'Fixture', 'Fixture', 'FX1 1FX', 'United Kingdom',
    'Fixture', 'fixture@example.test', 'Fixture', 'Fixture', 'FX1 1FX',
    'fixture', now(), now(), now()
FROM (VALUES
    (1001, 1, 2.46, 0, 0, 20, 0.50, 'active', 'United Kingdom'),
    (1002, 2, 1.01, 0, 0, 20, 0.00, 'active', 'United Kingdom'),
    (1003, 3, 10.00, 0, 0, 20, 2.00, 'active', 'United Kingdom'),
    (1004, 4, 10.00, 0, 0, 20, 2.00, 'cancelled', 'United Kingdom'),
    (1005, 4, 10.00, 0, 0, 20, 2.00, 'active', 'United Kingdom'),
    (1006, 5, 5.00, 0, 0, 20, 1.00, 'cancelled', 'United Kingdom'),
    (1007, 5, 10.00, 0, 0, 20, 2.00, 'active', 'United Kingdom'),
    (1008, 6, 10.00, 0, 0, 20, NULL, 'active', 'United Kingdom'),
    (1009, 7, 10.00, 5.00, 5.00, NULL, 3.00, 'active', 'United Kingdom'),
    (1010, 8, 10.00, 0, 0, 20, 0.50, 'active', 'United Kingdom'),
    (1011, 9, 10.00, 0, 0, 20, 2.00, 'active', 'Ireland'),
    (1012, 10, 10.00, 0, NULL, 20, 2.01, 'active', 'United Kingdom'),
    (1013, 11, 10.00, 4.125, 4.125, 20, 2.83, 'active', 'United Kingdom')
) v (external_id, reference, sub_total_net, shipping_total_net, original_shipping_total_net, shipping_vat_rate, tax_value, lifecycle_status, delivery_country);

INSERT INTO shopwired.order_products (
    order_id, order_external_id, external_id, title, sku, price, price_vat, total, total_vat, original_price, quantity, vat_rate, created_at, updated_at
)
SELECT o.id, v.order_external_id, v.external_id, 'Fixture', 'FIXTURE', v.price, v.price_vat, 0, 0, 0, v.quantity, v.vat_rate, now(), now()
FROM (VALUES
    (1001, 2001, 1.234999, 0.247000, 1, 20.000000),
    (1001, 2002, 1.234999, 0.247000, 1, 20.000000),
    (1002, 2003, 1.005000, 0.000000, 1, 0.000000),
    (1003, 2004, 10.000000, 2.000000, 1, 20.000000),
    (1004, 2005, 10.000000, 2.000000, 1, 20.000000),
    (1005, 2006, 10.000000, 2.000000, 1, 20.000000),
    (1006, 2007, 5.000000, 1.000000, 1, 20.000000),
    (1007, 2008, 10.000000, 2.000000, 1, 20.000000),
    (1008, 2009, 10.000000, 2.000000, 1, 20.000000),
    (1009, 2010, 10.000000, 2.000000, 1, 20.000000),
    (1010, 2011, 10.000000, 0.500000, 1, 5.000000),
    (1011, 2012, 10.000000, 2.000000, 1, 20.000000),
    (1012, 2013, 10.000000, 2.000000, 1, 20.000000),
    (1013, 2014, 10.000000, 2.000000, 1, 20.000000)
) v (order_external_id, external_id, price, price_vat, quantity, vat_rate)
JOIN shopwired.orders o ON o.external_id = v.order_external_id;

INSERT INTO shopwired.order_refunds (order_id, order_external_id, external_id, name, value, created_at, updated_at)
SELECT o.id, o.external_id, 3000 + o.external_id, 'Fixture', 1.00, now(), now()
FROM shopwired.orders o
WHERE o.external_id IN (1003, 1004);

\ir vat-replay.sql

ROLLBACK;

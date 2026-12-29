CREATE VIEW catalog.customers_view AS
SELECT
    id,
    external_id,
    email,
    first_name,
    last_name,
    is_trade,
    is_active,
    shopwired_created_at AS created_at,
    catalog.buyer_class_for_email(email) AS buyer_class
FROM shopwired.customers;

REVOKE ALL ON catalog.customers_view FROM PUBLIC, anon, authenticated, service_role;
GRANT ALL ON catalog.customers_view TO service_role;
GRANT SELECT, INSERT, UPDATE, DELETE ON catalog.customers_view TO authenticated;

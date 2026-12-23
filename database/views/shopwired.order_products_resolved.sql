CREATE VIEW shopwired.order_products_resolved AS
SELECT
    op.id,
    op.order_id,
    op.order_external_id,
    op.external_id,
    op.title,
    COALESCE(ed.sku_override, op.sku) AS sku,
    op.price,
    op.price_vat,
    op.total,
    op.total_vat,
    op.original_price,
    op.cost_price,
    op.quantity,
    COALESCE(
        op.vat_rate,
        CASE WHEN op.price > 0 AND op.price_vat / op.price * 100 < 1000 THEN ROUND(op.price_vat / op.price * 100) END
    )::numeric(5,1) AS vat_rate,
    op.comments,
    op.variation,
    op.custom_fields,
    op.is_preorder,
    op.preorder_date,
    op.variation_hash,
    op.created_at,
    op.updated_at,
    (op.vat_rate IS NULL AND op.price > 0 AND op.price_vat / op.price * 100 < 1000) AS vat_rate_derived
FROM shopwired.order_products op
LEFT JOIN shopwired.order_product_extra_data ed
    ON ed.order_external_id = op.order_external_id
    AND ed.external_id = op.external_id
    AND COALESCE(ed.variation_hash, '') = COALESCE(op.variation_hash, '');

REVOKE ALL ON shopwired.order_products_resolved FROM PUBLIC, anon, authenticated, service_role;
GRANT ALL ON shopwired.order_products_resolved TO service_role;
GRANT SELECT, INSERT, UPDATE, DELETE ON shopwired.order_products_resolved TO authenticated;

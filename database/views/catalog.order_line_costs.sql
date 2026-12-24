CREATE VIEW catalog.order_line_costs AS
SELECT shopwired_order_line_id, unit_cost, cost_source
FROM catalog.order_line_costs_between('-infinity', 'infinity');

COMMENT ON VIEW catalog.order_line_costs IS
'One row per shopwired.order_products_resolved line, with no order or line filters. unit_cost (net of VAT): '
'the Linnworks despatch cost, else for a pack sent with only some of its components those at their despatch '
'cost plus the others at their default supplier cost, else the default supplier cost of the linked stock '
'item, else (no linked stock item) that of the SKU''s stock item in catalog.sku_stock_items; NULL for the '
'custom product 1005684 and for lines with no cost. cost_source names it: linnworks_despatch, '
'linnworks_despatch_and_default_supplier, default_supplier, custom_product or NULL. Wraps '
'catalog.order_line_costs_between.';

REVOKE ALL ON catalog.order_line_costs FROM PUBLIC, anon, authenticated, service_role;
GRANT ALL ON catalog.order_line_costs TO service_role;
GRANT SELECT, INSERT, UPDATE, DELETE ON catalog.order_line_costs TO authenticated;

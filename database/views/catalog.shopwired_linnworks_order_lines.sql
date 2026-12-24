CREATE VIEW catalog.shopwired_linnworks_order_lines AS
SELECT shopwired_order_line_id, despatch_unit_cost, stock_item_id
FROM catalog.shopwired_linnworks_order_lines_between('-infinity', 'infinity');

COMMENT ON VIEW catalog.shopwired_linnworks_order_lines IS
'One row per line of a surviving ShopWired order. A line matches the Linnworks lines of its direct, split '
'and merged related orders whose sku, channel_sku or item_number equals its SKU, or whose own stock item''s '
'item_number does; when none does, those whose stock item is the SKU''s in catalog.sku_stock_items. '
'despatch_unit_cost: quantity-weighted average of the matched lines'' non-null despatch '
'unit cost over quantities above zero; when none and the line is a pack in linnworks.composite_definitions, '
'the sum of each component''s despatch unit cost times its units per pack as now defined, only when '
'those Linnworks orders hold enough costed top-level units of every component beyond the ones sold as '
'separate lines or merged in from other sales; otherwise NULL. stock_item_id: the matched stock item, '
'lower-cased, only when exactly one matched, otherwise NULL. Wraps '
'catalog.shopwired_linnworks_order_lines_between.';

REVOKE ALL ON catalog.shopwired_linnworks_order_lines FROM PUBLIC, anon, authenticated, service_role;
GRANT ALL ON catalog.shopwired_linnworks_order_lines TO service_role;
GRANT SELECT, INSERT, UPDATE, DELETE ON catalog.shopwired_linnworks_order_lines TO authenticated;

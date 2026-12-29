CREATE VIEW catalog.shopwired_linnworks_related_orders AS
SELECT shopwired_order_external_id, linnworks_order_id, link_type, depth, parent_linnworks_order_id
FROM catalog.shopwired_linnworks_related_orders_between('-infinity', 'infinity');

COMMENT ON VIEW catalog.shopwired_linnworks_related_orders IS
'Each surviving ShopWired order paired with every related Linnworks order: reference matches, then every '
'Linnworks order relation and resend, exchange or unknown-type return record followed forward. A listed '
'Linnworks order is related to the ShopWired order, not proven to hold its lines; line ownership comes from '
'line matching. link_type, from evidence only: direct, split, merged (candidate orders that may hold the '
'sale''s despatched lines), merge_source (merged away), resend, exchange, unclassified (no evidence names '
'a class, or the evidence conflicts). depth: fewest hops from a root original, NULL when the path back '
'passes through an order not yet synced. Wraps catalog.shopwired_linnworks_related_orders_between.';

REVOKE ALL ON catalog.shopwired_linnworks_related_orders FROM PUBLIC, anon, authenticated, service_role;
GRANT ALL ON catalog.shopwired_linnworks_related_orders TO service_role;
GRANT SELECT, INSERT, UPDATE, DELETE ON catalog.shopwired_linnworks_related_orders TO authenticated;

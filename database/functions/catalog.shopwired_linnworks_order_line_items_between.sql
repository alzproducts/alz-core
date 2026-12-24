-- intentional: PL/pgSQL: Postgres 17 plans a SQL function's body without its dates and ignores plan_cache_mode
-- there.
-- intentional: use_column: the returned column names are also PL/pgSQL variables, and the body means the columns.
-- intentional: deduplication covers only references with a copy in range, as the related-orders function does.
-- intentional: an unmatched line keeps one row with a NULL item, so the aggregate keeps every line.
-- intentional: `SET jit = off`, as Postgres costs catalog.sku_aliases' recursion far too high and would spend about a
-- second compiling a year's costs.
-- Related-order link types whose Linnworks orders may hold the sale's despatched lines.
-- value FULFILLING_LINK_TYPES = 'direct', 'split', 'merged'
-- Related-order link type of the sale's own Linnworks orders that were merged away into a fulfilling one.
-- value MERGED_AWAY_LINK_TYPE = 'merge_source'
-- A reference's order in one of these statuses is kept only when it has no other.
-- value SUPERSEDED_ORDER_STATUSES = 'cancelled', 'refunded'
-- Planner estimate for a twelve-month range: the default of 1000 steers joins on the result to nested loops.
-- value TWELVE_MONTH_ROWS = 50000
CREATE FUNCTION catalog.shopwired_linnworks_order_line_items_between(placed_from timestamptz, placed_before timestamptz)
RETURNS TABLE (
    shopwired_order_line_id uuid,
    linnworks_order_item_row_id uuid,
    stock_item_id text,
    quantity integer,
    despatch_unit_cost numeric,
    fulfilling_linnworks_order_ids uuid[],
    merged_away_linnworks_order_ids uuid[]
)
LANGUAGE plpgsql
STABLE
SECURITY DEFINER
ROWS {TWELVE_MONTH_ROWS}
SET search_path = ''
SET plan_cache_mode = force_custom_plan
SET jit = off
AS $fn$
#variable_conflict use_column
BEGIN
    RETURN QUERY
    WITH
range_references AS (
    SELECT DISTINCT o.reference
    FROM shopwired.orders o
    WHERE o.order_placed_at >= placed_from AND o.order_placed_at < placed_before
),
sales AS (
    SELECT s.external_id
    FROM (
        SELECT DISTINCT ON (o.reference) o.external_id, o.reference, o.order_placed_at
        FROM shopwired.orders o
        JOIN range_references rr ON rr.reference = o.reference
        ORDER BY o.reference,
                 CASE WHEN o.lifecycle_status IN ({SUPERSEDED_ORDER_STATUSES}) THEN 1 ELSE 0 END,
                 o.external_id DESC
    ) s
    WHERE s.order_placed_at >= placed_from AND s.order_placed_at < placed_before
),
line AS (
    SELECT op.id, op.order_external_id, op.sku, ssi.stock_item_id AS sku_stock_item_id
    FROM sales s
    JOIN shopwired.order_products_resolved op ON op.order_external_id = s.external_id
    LEFT JOIN catalog.sku_stock_items ssi ON ssi.sku = op.sku
),
stock_item AS (
    SELECT lower(stock_item_id) AS stock_item_id, array_agg(item_number) AS item_numbers
    FROM linnworks.stock_items
    GROUP BY lower(stock_item_id)
),
related_order AS MATERIALIZED (
    SELECT r.shopwired_order_external_id AS order_external_id, r.linnworks_order_id, r.link_type
    FROM catalog.shopwired_linnworks_related_orders_between(placed_from, placed_before) r
    WHERE r.link_type IN ({FULFILLING_LINK_TYPES}, {MERGED_AWAY_LINK_TYPE})
),
order_link AS (
    SELECT
        r.order_external_id,
        array_agg(r.linnworks_order_id) FILTER (WHERE r.link_type IN ({FULFILLING_LINK_TYPES})) AS fulfilling_ids,
        array_agg(r.linnworks_order_id) FILTER (WHERE r.link_type IN ({MERGED_AWAY_LINK_TYPE})) AS merged_away_ids
    FROM related_order r
    GROUP BY r.order_external_id
),
possible_match AS (
    SELECT
        l.id AS shopwired_order_line_id,
        l.sku_stock_item_id,
        c.row_id,
        lower(c.stock_item_id::text) AS stock_item_id,
        c.quantity,
        c.despatch_unit_cost,
        coalesce(l.sku IN (c.sku, c.channel_sku, c.item_number) OR l.sku = ANY (si.item_numbers), false) AS is_sku_match
    FROM line l
    JOIN related_order r ON r.order_external_id = l.order_external_id AND r.link_type IN ({FULFILLING_LINK_TYPES})
    JOIN linnworks.order_item_costs c ON c.linnworks_order_id = r.linnworks_order_id
    LEFT JOIN stock_item si ON si.stock_item_id = lower(c.stock_item_id::text)
    WHERE l.sku <> ''
),
matched AS (
    SELECT t.*
FROM (
    SELECT p.*, bool_or(p.is_sku_match) OVER (PARTITION BY p.shopwired_order_line_id) AS has_sku_match
    FROM possible_match p
    WHERE p.is_sku_match OR p.stock_item_id = p.sku_stock_item_id
) t
WHERE t.is_sku_match OR NOT t.has_sku_match
)
SELECT l.id, m.row_id, m.stock_item_id, m.quantity, m.despatch_unit_cost, ol.fulfilling_ids, ol.merged_away_ids
FROM line l
LEFT JOIN matched m ON m.shopwired_order_line_id = l.id
LEFT JOIN order_link ol ON ol.order_external_id = l.order_external_id;
END
$fn$;

COMMENT ON FUNCTION catalog.shopwired_linnworks_order_line_items_between IS
'One row per line of a surviving ShopWired order placed in range and each Linnworks line it matches: a '
'line of its direct, split or merged related orders whose sku, channel_sku or item_number equals its SKU, '
'or whose own stock item''s item_number does; when none does, one whose stock item is the SKU''s in '
'catalog.sku_stock_items. A line with no match has one row with NULL Linnworks line '
'columns. fulfilling_linnworks_order_ids: the ShopWired order''s direct, split and merged related orders; '
'merged_away_linnworks_order_ids: its merge_source ones; each NULL when there is none.';

REVOKE ALL ON FUNCTION catalog.shopwired_linnworks_order_line_items_between FROM PUBLIC, anon, authenticated, service_role;
GRANT EXECUTE ON FUNCTION catalog.shopwired_linnworks_order_line_items_between TO authenticated, service_role;

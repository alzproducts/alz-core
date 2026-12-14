<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Makes the product profit line functions fast enough for the Ads Exclude decisions.
 *
 * catalog.shopwired_linnworks_related_orders_between reads only the Linnworks relations and returns reachable from the
 * range's own orders, instead of every relation and return. catalog.product_profit_line_figures_between computes each
 * sale line's despatch cost, unit cost, returns and refunds from one call to the line items function; the order lines,
 * line costs and adjustments functions now read it, so their logic has one home and their output is unchanged.
 * catalog.product_profit_daily_between sums the product profit report's line figures per live SKU, payment type and
 * London day, for the decisions function to read once.
 *
 * The functions that do the work are PL/pgSQL with plan_cache_mode force_custom_plan: SQL functions that are SECURITY
 * DEFINER are planned with generic parameters, which estimate a range of orders at a handful of rows and pick nested
 * loops that rescan the related orders. Every set-returning function carries a ROWS estimate near its real size.
 *
 * Business values the new SQL introduces are constants below; the SQL refers to them only by {NAME}.
 *
 * @see 2026_12_05_200000_create_catalog_shopwired_linnworks_related_orders_between_function
 * @see 2026_12_05_300000_create_catalog_order_lines_and_line_costs_between_functions
 * @see 2026_12_07_200000_create_catalog_product_profit_line_adjustments_between_function
 */
return new class extends Migration {
    /** Profit days are calendar days in the business's own time zone. */
    private const string BUSINESS_TIMEZONE = 'Europe/London';

    /** The Linnworks relation that merges a child order into its parent; every other relation runs parent to child. */
    private const string MERGE_LINK_TYPE = 'ORDER MERGE';

    /** The Linnworks relation that splits a parent order into children. */
    private const string SPLIT_LINK_TYPE = 'SPLIT';

    /** Return rows that send nothing new, so their new order is not reached from the sale. */
    private const array NON_REPLACEMENT_RETURN_ROW_TYPES = ['0', 'RETURN', 'RETURNBOOKING', 'RETURNREFUND', 'EXCHANGEBOOKING'];

    /** Actioned return rows whose units are taken out of the sale line. */
    private const array COUNTED_RETURN_ROW_TYPES = ['RETURN', 'RETURNREFUND', 'EXCHANGE', '0', '1'];

    /** The ShopWired SKU of made-to-order products, which carry no cost. */
    private const string CUSTOM_PRODUCT_SKU = '1005684';

    /** Supplier prices count as a cost only in this currency; a blank currency is this one. */
    private const string COST_CURRENCY = 'GBP';

    private const string CUSTOM_PRODUCT_COST_SOURCE = 'custom_product';

    private const string DESPATCH_COST_SOURCE = 'linnworks_despatch';

    private const string SUPPLIER_COST_SOURCE = 'default_supplier';

    private const string RELATED_ORDERS = 'catalog.shopwired_linnworks_related_orders_between(timestamptz, timestamptz)';

    private const string LINE_ITEMS = 'catalog.shopwired_linnworks_order_line_items_between(timestamptz, timestamptz)';

    private const string LINE_FIGURES = 'catalog.product_profit_line_figures_between(timestamptz, timestamptz)';

    private const string DAILY = 'catalog.product_profit_daily_between(timestamptz, timestamptz)';

    private const string CREATE_RELATED_ORDERS = <<<'SQL'
        CREATE OR REPLACE FUNCTION catalog.shopwired_linnworks_related_orders_between(placed_from timestamptz, placed_before timestamptz)
        RETURNS TABLE (
            shopwired_order_external_id integer,
            linnworks_order_id uuid,
            link_type text,
            depth integer,
            parent_linnworks_order_id uuid
        )
        LANGUAGE sql
        STABLE
        SECURITY DEFINER
        SET search_path = ''
        ROWS 10000
        AS $fn$
        WITH RECURSIVE
        range_references AS (
            SELECT DISTINCT o.reference
            FROM shopwired.orders o
            WHERE o.order_placed_at >= placed_from AND o.order_placed_at < placed_before
        ),
        sales AS (
            SELECT s.external_id, s.reference
            FROM (
                SELECT DISTINCT ON (o.reference) o.external_id, o.reference, o.order_placed_at
                FROM shopwired.orders o
                JOIN range_references rr ON rr.reference = o.reference
                ORDER BY o.reference,
                         CASE WHEN o.lifecycle_status IN ('cancelled', 'refunded') THEN 1 ELSE 0 END,
                         o.external_id DESC
            ) s
            WHERE s.order_placed_at >= placed_from AND s.order_placed_at < placed_before
        ),
        by_secondary_reference AS (
            SELECT s.external_id AS sale_id, lo.linnworks_order_id
            FROM sales s
            JOIN shopwired.orders o ON o.reference = s.reference
            JOIN linnworks.orders lo ON lo.secondary_reference = o.external_id::text
            WHERE lo.secondary_reference IS DISTINCT FROM lo.reference_num
        ),
        matched AS (
            SELECT sale_id, linnworks_order_id FROM by_secondary_reference
            UNION
            SELECT s.external_id, lo.linnworks_order_id
            FROM sales s
            JOIN linnworks.orders lo ON lo.reference_num = 'A' || s.reference::text
            WHERE lo.secondary_reference IS NOT DISTINCT FROM lo.reference_num
                OR NOT EXISTS (SELECT 1 FROM shopwired.orders o WHERE o.external_id::text = lo.secondary_reference)
        ),
        reach (node_id) AS (
            SELECT m.linnworks_order_id FROM matched m
            UNION
            SELECT nx.to_id
            FROM reach r
            CROSS JOIN LATERAL (
                SELECT rl.child_linnworks_order_id AS to_id
                FROM linnworks.order_relations rl
                WHERE rl.parent_linnworks_order_id = r.node_id AND rl.link_type <> {MERGE_LINK_TYPE}
                UNION ALL
                SELECT rl.parent_linnworks_order_id
                FROM linnworks.order_relations rl
                WHERE rl.child_linnworks_order_id = r.node_id AND rl.link_type = {MERGE_LINK_TYPE}
                UNION ALL
                SELECT rt.fk_new_order_id
                FROM linnworks.order_returns rt
                WHERE rt.fk_order_id = r.node_id
                    AND NOT rt.b_logical_delete
                    AND rt.fk_new_order_id IS NOT NULL
                    AND rt.row_type NOT IN ({NON_REPLACEMENT_RETURN_ROW_TYPES})
            ) nx
            WHERE EXISTS (SELECT 1 FROM linnworks.orders t WHERE t.linnworks_order_id = nx.to_id)
        ),
        relations AS MATERIALIZED (
            SELECT r.parent_linnworks_order_id AS parent_id, r.child_linnworks_order_id AS child_id, r.link_type::text AS link_type
            FROM linnworks.order_relations r
            WHERE r.parent_linnworks_order_id IN (SELECT node_id FROM reach)
                OR r.child_linnworks_order_id IN (SELECT node_id FROM reach)
        ),
        return_edges AS MATERIALIZED (
            SELECT
                rt.fk_order_id AS parent_id,
                rt.fk_new_order_id AS child_id,
                CASE
                    WHEN rt.row_type IN ('2', 'RESEND') THEN 'resend'
                    WHEN rt.row_type IN ('1', 'EXCHANGE') THEN 'exchange'
                    ELSE 'unknown'
                END AS kind
            FROM linnworks.order_returns rt
            WHERE NOT rt.b_logical_delete
                AND rt.fk_new_order_id IS NOT NULL
                AND rt.row_type NOT IN ({NON_REPLACEMENT_RETURN_ROW_TYPES})
                AND (rt.fk_order_id IN (SELECT node_id FROM reach) OR rt.fk_new_order_id IN (SELECT node_id FROM reach))
        ),
        evidence AS (
            SELECT
                ev.node_id,
                bool_or(ev.kind = 'merge_child') AS merge_child,
                bool_or(ev.kind = 'split_child') AS split_child,
                CASE
                    WHEN bool_or(ev.kind = 'resend_row') AND bool_or(ev.kind = 'exchange_row') THEN 'unclassified'
                    WHEN bool_or(ev.kind = 'resend_row') THEN 'resend'
                    WHEN bool_or(ev.kind = 'exchange_row') THEN 'exchange'
                    WHEN bool_or(ev.kind = 'resend_relation') AND bool_or(ev.kind = 'exchange_relation') THEN 'unclassified'
                    WHEN bool_or(ev.kind = 'resend_relation') THEN 'resend'
                    WHEN bool_or(ev.kind = 'exchange_relation') THEN 'exchange'
                    WHEN bool_or(ev.kind IN ('other_relation', 'unknown_row')) THEN 'unclassified'
                END AS own_class
            FROM (
                SELECT
                    child_id AS node_id,
                    CASE link_type
                        WHEN {MERGE_LINK_TYPE} THEN 'merge_child'
                        WHEN {SPLIT_LINK_TYPE} THEN 'split_child'
                        WHEN 'Order item resend' THEN 'resend_relation'
                        WHEN 'Order item exchange' THEN 'exchange_relation'
                        ELSE 'other_relation'
                    END AS kind
                FROM relations
                UNION ALL
                SELECT child_id, kind || '_row' FROM return_edges
            ) ev
            GROUP BY ev.node_id
        ),
        edges AS MATERIALIZED (
            SELECT e.from_id, e.to_id, bool_or(e.branch_edge) AS branch_edge, ev.own_class AS to_class
            FROM (
                SELECT
                    CASE WHEN link_type = {MERGE_LINK_TYPE} THEN child_id ELSE parent_id END AS from_id,
                    CASE WHEN link_type = {MERGE_LINK_TYPE} THEN parent_id ELSE child_id END AS to_id,
                    link_type NOT IN ({MERGE_LINK_TYPE}, {SPLIT_LINK_TYPE}) AS branch_edge
                FROM relations
                UNION ALL
                SELECT parent_id, child_id, true FROM return_edges
            ) e
            JOIN linnworks.orders f ON f.linnworks_order_id = e.from_id
            JOIN linnworks.orders t ON t.linnworks_order_id = e.to_id
            LEFT JOIN evidence ev ON ev.node_id = e.to_id
            GROUP BY e.from_id, e.to_id, ev.own_class
        ),
        seeds AS (
            SELECT
                m.sale_id,
                m.linnworks_order_id AS node_id,
                ev.own_class,
                ev.node_id IS NULL OR (ev.own_class IS NULL AND NOT ev.split_child) AS from_root
            FROM matched m
            LEFT JOIN evidence ev ON ev.node_id = m.linnworks_order_id
        ),
        walk (sale_id, node_id, reached_from_id, hops, from_root, branch_above, branch_here, branch_edge_in, path) AS (
            SELECT sale_id, node_id, NULL::uuid, 0, from_root, NULL::text, own_class, false, ARRAY[node_id]
            FROM seeds
            UNION ALL
            SELECT
                w.sale_id,
                e.to_id,
                w.node_id,
                w.hops + 1,
                w.from_root,
                w.branch_here,
                COALESCE(e.to_class, w.branch_here),
                e.branch_edge,
                w.path || e.to_id
            FROM walk w
            JOIN edges e ON e.from_id = w.node_id
            WHERE e.to_id <> ALL (w.path)
        ),
        seed_entries AS (
            SELECT s.sale_id, s.node_id, r.parent_linnworks_order_id AS entry_id
            FROM seeds s
            JOIN linnworks.order_relations r ON r.child_linnworks_order_id = s.node_id AND r.link_type = {SPLIT_LINK_TYPE}
            UNION ALL
            SELECT s.sale_id, s.node_id, r.child_linnworks_order_id
            FROM seeds s
            JOIN linnworks.order_relations r ON r.parent_linnworks_order_id = s.node_id AND r.link_type = {MERGE_LINK_TYPE}
        ),
        entered_seeds AS (
            SELECT DISTINCT se.sale_id, se.node_id
            FROM seed_entries se
            JOIN walk w ON w.sale_id = se.sale_id AND w.node_id = se.entry_id
            WHERE se.node_id <> ALL (w.path)
        ),
        kept AS (
            SELECT w.*
            FROM walk w
            WHERE NOT EXISTS (
                SELECT 1 FROM entered_seeds es WHERE es.sale_id = w.sale_id AND es.node_id = w.path[1]
            )
        ),
        reached AS (
            SELECT
                sale_id,
                node_id,
                bool_or(branch_above IS NULL) AS on_sale_path,
                count(DISTINCT branch_above) AS branch_classes,
                min(branch_above) AS branch_class,
                min(hops) FILTER (WHERE from_root AND branch_above IS NULL) AS sale_depth,
                min(hops) FILTER (WHERE from_root) AS root_depth,
                min(hops) FILTER (WHERE from_root AND branch_edge_in) AS evidence_depth
            FROM kept
            GROUP BY sale_id, node_id
        ),
        merge_parent AS (
            SELECT DISTINCT ON (r.child_id) r.child_id, r.parent_id
            FROM relations r
            LEFT JOIN linnworks.orders p ON p.linnworks_order_id = r.parent_id
            WHERE r.link_type = {MERGE_LINK_TYPE}
            ORDER BY r.child_id, p.linnworks_order_id IS NULL, p.num_order_id, r.parent_id
        ),
        split_parent AS (
            SELECT DISTINCT ON (r.child_id) r.child_id, r.parent_id
            FROM relations r
            LEFT JOIN linnworks.orders p ON p.linnworks_order_id = r.parent_id
            WHERE r.link_type = {SPLIT_LINK_TYPE}
            ORDER BY r.child_id, p.linnworks_order_id IS NULL, p.num_order_id, r.parent_id
        ),
        classified AS (
            SELECT
                rc.*,
                mp.parent_id AS merge_parent_id,
                sp.parent_id AS split_parent_id,
                CASE
                    WHEN ev.merge_child THEN 'merge_source'
                    WHEN ev.own_class IS NOT NULL THEN 'evidence'
                    WHEN NOT rc.on_sale_path THEN 'inherited'
                    ELSE 'sale'
                END AS basis,
                CASE
                    WHEN ev.merge_child THEN 'merge_source'
                    WHEN ev.own_class IS NOT NULL THEN ev.own_class
                    WHEN NOT rc.on_sale_path AND rc.branch_classes = 1 THEN rc.branch_class
                    WHEN NOT rc.on_sale_path THEN 'unclassified'
                    WHEN ev.split_child THEN 'split'
                    WHEN m.linnworks_order_id IS NOT NULL THEN 'direct'
                    ELSE 'merged'
                END AS link_type
            FROM reached rc
            LEFT JOIN evidence ev ON ev.node_id = rc.node_id
            LEFT JOIN matched m ON m.sale_id = rc.sale_id AND m.linnworks_order_id = rc.node_id
            LEFT JOIN merge_parent mp ON mp.child_id = rc.node_id
            LEFT JOIN split_parent sp ON sp.child_id = rc.node_id
        ),
        reaching_parent AS (
            SELECT DISTINCT ON (w.sale_id, w.node_id) w.sale_id, w.node_id, w.reached_from_id
            FROM kept w
            JOIN classified c ON c.sale_id = w.sale_id AND c.node_id = w.node_id
            JOIN linnworks.orders p ON p.linnworks_order_id = w.reached_from_id
            WHERE (c.basis = 'evidence' AND w.branch_edge_in)
                OR c.basis = 'inherited'
                OR (c.link_type = 'merged' AND w.branch_above IS NULL)
            ORDER BY w.sale_id, w.node_id, w.from_root DESC, w.hops, p.num_order_id
        )
        SELECT
            c.sale_id,
            c.node_id,
            c.link_type,
            CASE
                WHEN c.link_type = 'direct' THEN 0
                WHEN c.basis = 'merge_source' THEN coalesce(c.sale_depth, c.root_depth)
                WHEN c.basis = 'evidence' THEN c.evidence_depth
                WHEN c.basis = 'inherited' THEN c.root_depth
                ELSE c.sale_depth
            END,
            CASE
                WHEN c.basis = 'merge_source' THEN c.merge_parent_id
                WHEN c.link_type = 'split' THEN c.split_parent_id
                WHEN c.link_type = 'direct' THEN NULL
                ELSE rp.reached_from_id
            END
        FROM classified c
        LEFT JOIN reaching_parent rp ON rp.sale_id = c.sale_id AND rp.node_id = c.node_id
        $fn$
        SQL;

    private const string CREATE_LINE_ITEMS = <<<'SQL'
        CREATE OR REPLACE FUNCTION catalog.shopwired_linnworks_order_line_items_between(placed_from timestamptz, placed_before timestamptz)
        RETURNS TABLE (
            shopwired_order_line_id uuid,
            linnworks_order_item_row_id uuid,
            stock_item_id text,
            quantity integer,
            despatch_unit_cost numeric,
            tax_rate numeric
        )
        LANGUAGE plpgsql
        STABLE
        SECURITY DEFINER
        SET search_path = ''
        SET plan_cache_mode = force_custom_plan
        ROWS 10000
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
                         CASE WHEN o.lifecycle_status IN ('cancelled', 'refunded') THEN 1 ELSE 0 END,
                         o.external_id DESC
            ) s
            WHERE s.order_placed_at >= placed_from AND s.order_placed_at < placed_before
        ),
        line AS (
            SELECT op.id, op.order_external_id, op.sku
            FROM sales s
            JOIN shopwired.order_products_resolved op ON op.order_external_id = s.external_id
        ),
        stock_item AS (
            SELECT lower(si.stock_item_id) AS stock_item_id, array_agg(si.item_number) AS item_numbers
            FROM linnworks.stock_items si
            GROUP BY lower(si.stock_item_id)
        ),
        related AS MATERIALIZED (
            SELECT r.shopwired_order_external_id, r.linnworks_order_id
            FROM catalog.shopwired_linnworks_related_orders_between(placed_from, placed_before) r
            WHERE r.link_type IN ('direct', 'split', 'merged')
        ),
        order_item AS MATERIALIZED (
            SELECT i.linnworks_order_id, i.row_id, i.parent_item_id, i.stock_item_id, i.sku, i.channel_sku, i.item_number,
                i.quantity, i.despatch_stock_unit_cost, i.is_service, i.tax_rate
            FROM linnworks.order_items i
            WHERE i.linnworks_order_id IN (SELECT r.linnworks_order_id FROM related r)
        ),
        -- intentional: linnworks.order_item_costs' despatch cost rule, costed once per related order here because the view's
        -- per-item child lookup runs once per sale line when joined.
        child_cost AS (
            SELECT ch.linnworks_order_id, ch.parent_item_id,
                bool_and(ch.despatch_stock_unit_cost > 0) AS all_costed,
                sum(ch.despatch_stock_unit_cost * ch.quantity) AS total_cost
            FROM order_item ch
            WHERE ch.parent_item_id IS NOT NULL
            GROUP BY ch.linnworks_order_id, ch.parent_item_id
        ),
        item_cost AS (
            SELECT i.linnworks_order_id, i.row_id, i.stock_item_id, i.sku, i.channel_sku, i.item_number, i.quantity, i.tax_rate,
                CASE
                    WHEN c.parent_item_id IS NULL THEN NULLIF(GREATEST(i.despatch_stock_unit_cost, 0), 0)
                    WHEN c.all_costed AND i.quantity > 0 AND c.total_cost > 0 THEN c.total_cost / i.quantity
                END AS despatch_unit_cost
            FROM order_item i
            LEFT JOIN child_cost c ON c.linnworks_order_id = i.linnworks_order_id AND c.parent_item_id = i.row_id
            WHERE i.parent_item_id IS NULL AND NOT i.is_service
        ),
        matched AS (
            SELECT l.id AS shopwired_order_line_id, c.row_id, lower(c.stock_item_id::text) AS stock_item_id, c.quantity,
                c.despatch_unit_cost, c.tax_rate
            FROM line l
            JOIN related r ON r.shopwired_order_external_id = l.order_external_id
            JOIN item_cost c ON c.linnworks_order_id = r.linnworks_order_id
            LEFT JOIN stock_item si ON si.stock_item_id = lower(c.stock_item_id::text)
            WHERE l.sku <> ''
                AND (l.sku IN (c.sku, c.channel_sku, c.item_number) OR l.sku = ANY (si.item_numbers))
        )
        SELECT l.id, m.row_id, m.stock_item_id, m.quantity, m.despatch_unit_cost, m.tax_rate
        FROM line l
        LEFT JOIN matched m ON m.shopwired_order_line_id = l.id;
        END
        $fn$
        SQL;

    private const string CREATE_LINE_FIGURES = <<<'SQL'
        CREATE OR REPLACE FUNCTION catalog.product_profit_line_figures_between(placed_from timestamptz, placed_before timestamptz)
        RETURNS TABLE (
            shopwired_order_line_id uuid,
            linked boolean,
            despatch_unit_cost numeric,
            stock_item_id text,
            unit_cost numeric,
            cost_source text,
            adjusted boolean,
            returned_units integer,
            refunds numeric
        )
        LANGUAGE plpgsql
        STABLE
        SECURITY DEFINER
        SET search_path = ''
        SET plan_cache_mode = force_custom_plan
        ROWS 10000
        AS $fn$
        #variable_conflict use_column
        BEGIN
        RETURN QUERY
        WITH
        item AS MATERIALIZED (
            SELECT i.shopwired_order_line_id, i.linnworks_order_item_row_id, i.stock_item_id, i.quantity, i.despatch_unit_cost, i.tax_rate
            FROM catalog.shopwired_linnworks_order_line_items_between(placed_from, placed_before) i
        ),
        linked_line AS (
            SELECT
                i.shopwired_order_line_id,
                sum(i.despatch_unit_cost * i.quantity) FILTER (WHERE i.despatch_unit_cost IS NOT NULL AND i.quantity > 0)
                    / NULLIF(sum(i.quantity) FILTER (WHERE i.despatch_unit_cost IS NOT NULL AND i.quantity > 0), 0)
                    AS despatch_unit_cost,
                CASE WHEN count(DISTINCT i.stock_item_id) = 1 THEN min(i.stock_item_id) END AS stock_item_id
            FROM item i
            GROUP BY i.shopwired_order_line_id
        ),
        line AS (
            SELECT op.id, op.sku
            FROM shopwired.orders o
            JOIN shopwired.order_products_resolved op ON op.order_id = o.id
            WHERE o.order_placed_at >= placed_from AND o.order_placed_at < placed_before
        ),
        default_supplier_cost AS (
            SELECT DISTINCT ON (lower(s.stock_item_id))
                lower(s.stock_item_id) AS stock_item_id,
                CASE
                    WHEN s.purchase_price > 0 AND coalesce(nullif(s.supplier_currency, ''), {COST_CURRENCY}) = {COST_CURRENCY}
                        THEN s.purchase_price
                END AS unit_cost
            FROM linnworks.stock_item_suppliers s
            WHERE s.is_default
            ORDER BY lower(s.stock_item_id), s.supplier_id, s.updated_at DESC, s.id
        ),
        sku_stock_item AS (
            SELECT si.item_number, min(lower(si.stock_item_id)) AS stock_item_id
            FROM linnworks.stock_items si
            WHERE si.item_number <> ''
            GROUP BY si.item_number
            HAVING count(DISTINCT lower(si.stock_item_id)) = 1
        ),
        costed AS (
            SELECT
                l.id,
                l.sku,
                lk.shopwired_order_line_id IS NOT NULL AS linked,
                lk.despatch_unit_cost,
                lk.stock_item_id,
                CASE WHEN l.sku <> {CUSTOM_PRODUCT_SKU} THEN lk.despatch_unit_cost END AS despatch_cost,
                CASE WHEN l.sku <> {CUSTOM_PRODUCT_SKU} THEN coalesce(by_link.unit_cost, by_sku.unit_cost) END AS supplier_cost
            FROM line l
            LEFT JOIN linked_line lk ON lk.shopwired_order_line_id = l.id
            LEFT JOIN default_supplier_cost by_link ON by_link.stock_item_id = lk.stock_item_id
            LEFT JOIN sku_stock_item ssi ON lk.stock_item_id IS NULL AND ssi.item_number = l.sku
            LEFT JOIN default_supplier_cost by_sku ON by_sku.stock_item_id = ssi.stock_item_id
        ),
        pair AS MATERIALIZED (
            SELECT
                p.shopwired_order_line_id,
                p.linnworks_order_item_row_id AS row_id,
                op.quantity,
                coalesce(op.vat_rate, p.tax_rate, 0) AS vat_rate,
                sum(op.quantity) OVER item_lines AS item_line_quantity,
                count(*) OVER item_lines AS item_line_count,
                coalesce(sum(op.quantity) OVER earlier_item_lines, 0) AS earlier_line_quantity
            FROM item p
            JOIN shopwired.order_products_resolved op ON op.id = p.shopwired_order_line_id
            WHERE p.linnworks_order_item_row_id IS NOT NULL
            WINDOW
                item_lines AS (PARTITION BY p.linnworks_order_item_row_id),
                earlier_item_lines AS (
                    PARTITION BY p.linnworks_order_item_row_id ORDER BY p.shopwired_order_line_id
                    ROWS BETWEEN UNBOUNDED PRECEDING AND 1 PRECEDING
                )
        ),
        counted_return AS (
            SELECT rt.fk_order_item_row_id AS row_id, rt.return_qty, rt.fk_refund_row_id
            FROM linnworks.order_returns rt
            WHERE rt.actioned
                AND NOT rt.b_logical_delete
                AND rt.row_type IN ({COUNTED_RETURN_ROW_TYPES})
        ),
        item_return AS (
            SELECT rt.row_id, sum(rt.return_qty) AS units
            FROM counted_return rt
            WHERE rt.row_id IN (SELECT pr.row_id FROM pair pr)
            GROUP BY rt.row_id
        ),
        item_refund AS (
            SELECT rf.fk_order_item_id AS row_id, sum(rf.amount) AS amount
            FROM linnworks.order_refunds rf
            WHERE rf.actioned
                AND rf.fk_order_item_id IN (SELECT pr.row_id FROM pair pr)
                AND NOT EXISTS (SELECT 1 FROM counted_return rt WHERE rt.fk_refund_row_id = rf.pk_refund_row_id)
            GROUP BY rf.fk_order_item_id
        ),
        share AS (
            SELECT
                p.shopwired_order_line_id,
                p.quantity,
                least(p.quantity, greatest(0, coalesce(rt.units, 0) - p.earlier_line_quantity)) AS returned_units,
                coalesce(rf.amount, 0)
                    * CASE
                        WHEN p.item_line_quantity > 0 THEN p.quantity::numeric / p.item_line_quantity
                        ELSE 1.0 / p.item_line_count
                    END
                    / (1 + p.vat_rate / 100) AS refunds
            FROM pair p
            LEFT JOIN item_return rt ON rt.row_id = p.row_id
            LEFT JOIN item_refund rf ON rf.row_id = p.row_id
            WHERE rt.row_id IS NOT NULL OR rf.row_id IS NOT NULL
        ),
        adjustment AS (
            SELECT s.shopwired_order_line_id, least(max(s.quantity), sum(s.returned_units))::integer AS returned_units, sum(s.refunds) AS refunds
            FROM share s
            GROUP BY s.shopwired_order_line_id
        )
        SELECT
            c.id,
            c.linked,
            c.despatch_unit_cost,
            c.stock_item_id,
            coalesce(c.despatch_cost, c.supplier_cost),
            CASE
                WHEN c.sku = {CUSTOM_PRODUCT_SKU} THEN {CUSTOM_PRODUCT_COST_SOURCE}
                WHEN c.despatch_cost IS NOT NULL THEN {DESPATCH_COST_SOURCE}
                WHEN c.supplier_cost IS NOT NULL THEN {SUPPLIER_COST_SOURCE}
            END,
            a.shopwired_order_line_id IS NOT NULL,
            a.returned_units,
            a.refunds
        FROM costed c
        LEFT JOIN adjustment a ON a.shopwired_order_line_id = c.id;
        END
        $fn$
        SQL;

    private const string CREATE_ORDER_LINES = <<<'SQL'
        CREATE OR REPLACE FUNCTION catalog.shopwired_linnworks_order_lines_between(placed_from timestamptz, placed_before timestamptz)
        RETURNS TABLE (shopwired_order_line_id uuid, despatch_unit_cost numeric, stock_item_id text)
        LANGUAGE sql STABLE SECURITY DEFINER SET search_path = '' ROWS 10000
        AS $fn$
        SELECT f.shopwired_order_line_id, f.despatch_unit_cost, f.stock_item_id
        FROM catalog.product_profit_line_figures_between(placed_from, placed_before) f
        WHERE f.linked
        $fn$
        SQL;

    private const string CREATE_LINE_COSTS = <<<'SQL'
        CREATE OR REPLACE FUNCTION catalog.order_line_costs_between(placed_from timestamptz, placed_before timestamptz)
        RETURNS TABLE (shopwired_order_line_id uuid, unit_cost numeric, cost_source text)
        LANGUAGE sql STABLE SECURITY DEFINER SET search_path = '' ROWS 10000
        AS $fn$
        SELECT f.shopwired_order_line_id, f.unit_cost, f.cost_source
        FROM catalog.product_profit_line_figures_between(placed_from, placed_before) f
        $fn$
        SQL;

    private const string CREATE_ADJUSTMENTS = <<<'SQL'
        CREATE OR REPLACE FUNCTION catalog.product_profit_line_adjustments_between(placed_from timestamptz, placed_before timestamptz)
        RETURNS TABLE (shopwired_order_line_id uuid, returned_units integer, refunds numeric)
        LANGUAGE sql STABLE SECURITY DEFINER SET search_path = ''
        AS $fn$
        SELECT f.shopwired_order_line_id, f.returned_units, f.refunds
        FROM catalog.product_profit_line_figures_between(placed_from, placed_before) f
        WHERE f.adjusted
        $fn$
        SQL;

    private const string CREATE_DAILY = <<<'SQL'
        CREATE OR REPLACE FUNCTION catalog.product_profit_daily_between(placed_from timestamptz, placed_before timestamptz)
        RETURNS TABLE (
            sku text,
            payment_type text,
            placed_on date,
            orders bigint,
            units bigint,
            net_sales numeric,
            cost numeric,
            absorbed_delivery_estimate numeric,
            refunds numeric,
            gross_profit numeric,
            lines_without_cost bigint
        )
        LANGUAGE plpgsql
        STABLE
        SECURITY DEFINER
        SET search_path = ''
        SET plan_cache_mode = force_custom_plan
        ROWS 10000
        AS $fn$
        #variable_conflict use_column
        BEGIN
        RETURN QUERY
        WITH
        figure AS MATERIALIZED (
            SELECT f.shopwired_order_line_id, f.unit_cost, f.returned_units, f.refunds
            FROM catalog.product_profit_line_figures_between(placed_from, placed_before) f
        ),
        alias AS MATERIALIZED (
            SELECT a.map_sku, a.live_sku
            FROM catalog.sku_aliases a
        ),
        line AS (
            SELECT
                coalesce(a.live_sku, l.sku)::text AS sku,
                l.payment_type,
                (l.placed_at AT TIME ZONE {BUSINESS_TIMEZONE})::date AS placed_on,
                l.order_external_id,
                k.quantity,
                CASE WHEN r.returned = 0 THEN l.net_sales ELSE l.net_sales * k.quantity / l.quantity END AS net_sales,
                f.unit_cost * k.quantity AS cost,
                coalesce(l.absorbed_delivery_estimate, 0) AS absorbed_delivery_estimate,
                coalesce(f.refunds, 0) AS refunds
            FROM catalog.product_profit_sale_lines l
            LEFT JOIN figure f ON f.shopwired_order_line_id = l.shopwired_order_line_id
            LEFT JOIN alias a ON a.map_sku = l.sku
            CROSS JOIN LATERAL (SELECT coalesce(f.returned_units, 0) AS returned) r
            CROSS JOIN LATERAL (SELECT l.quantity - r.returned AS quantity) k
            WHERE l.placed_at >= placed_from AND l.placed_at < placed_before
        )
        SELECT
            line.sku,
            line.payment_type,
            line.placed_on,
            count(DISTINCT line.order_external_id),
            sum(line.quantity)::bigint,
            sum(line.net_sales),
            coalesce(sum(line.cost), 0),
            sum(line.absorbed_delivery_estimate),
            sum(line.refunds),
            sum(line.net_sales) - coalesce(sum(line.cost), 0) - sum(line.absorbed_delivery_estimate) - sum(line.refunds),
            count(*) FILTER (WHERE line.cost IS NULL)
        FROM line
        GROUP BY line.sku, line.payment_type, line.placed_on;
        END
        $fn$
        SQL;

    /** The definitions this migration replaces, restored by down(). */
    private const string PREVIOUS_RELATED_ORDERS = <<<'SQL'
        CREATE OR REPLACE FUNCTION catalog.shopwired_linnworks_related_orders_between(placed_from timestamp with time zone, placed_before timestamp with time zone)
         RETURNS TABLE(shopwired_order_external_id integer, linnworks_order_id uuid, link_type text, depth integer, parent_linnworks_order_id uuid)
         LANGUAGE sql
         STABLE SECURITY DEFINER
         SET search_path TO ''
        AS $function$
        WITH RECURSIVE
        relations AS (
            SELECT r.parent_linnworks_order_id AS parent_id, r.child_linnworks_order_id AS child_id, r.link_type::text AS link_type
            FROM linnworks.order_relations r
        ),
        return_edges AS (
            SELECT
                rt.fk_order_id AS parent_id,
                rt.fk_new_order_id AS child_id,
                CASE
                    WHEN rt.row_type IN ('2', 'RESEND') THEN 'resend'
                    WHEN rt.row_type IN ('1', 'EXCHANGE') THEN 'exchange'
                    ELSE 'unknown'
                END AS kind
            FROM linnworks.order_returns rt
            WHERE NOT rt.b_logical_delete
                AND rt.fk_new_order_id IS NOT NULL
                AND rt.row_type NOT IN ('0', 'RETURN', 'RETURNBOOKING', 'RETURNREFUND', 'EXCHANGEBOOKING')
        ),
        evidence AS (
            SELECT
                ev.node_id,
                bool_or(ev.kind = 'merge_child') AS merge_child,
                bool_or(ev.kind = 'split_child') AS split_child,
                CASE
                    WHEN bool_or(ev.kind = 'resend_row') AND bool_or(ev.kind = 'exchange_row') THEN 'unclassified'
                    WHEN bool_or(ev.kind = 'resend_row') THEN 'resend'
                    WHEN bool_or(ev.kind = 'exchange_row') THEN 'exchange'
                    WHEN bool_or(ev.kind = 'resend_relation') AND bool_or(ev.kind = 'exchange_relation') THEN 'unclassified'
                    WHEN bool_or(ev.kind = 'resend_relation') THEN 'resend'
                    WHEN bool_or(ev.kind = 'exchange_relation') THEN 'exchange'
                    WHEN bool_or(ev.kind IN ('other_relation', 'unknown_row')) THEN 'unclassified'
                END AS own_class
            FROM (
                SELECT
                    child_id AS node_id,
                    CASE link_type
                        WHEN 'ORDER MERGE' THEN 'merge_child'
                        WHEN 'SPLIT' THEN 'split_child'
                        WHEN 'Order item resend' THEN 'resend_relation'
                        WHEN 'Order item exchange' THEN 'exchange_relation'
                        ELSE 'other_relation'
                    END AS kind
                FROM relations
                UNION ALL
                SELECT child_id, kind || '_row' FROM return_edges
            ) ev
            GROUP BY ev.node_id
        ),
        edges AS MATERIALIZED (
            SELECT e.from_id, e.to_id, bool_or(e.branch_edge) AS branch_edge, ev.own_class AS to_class
            FROM (
                SELECT
                    CASE WHEN link_type = 'ORDER MERGE' THEN child_id ELSE parent_id END AS from_id,
                    CASE WHEN link_type = 'ORDER MERGE' THEN parent_id ELSE child_id END AS to_id,
                    link_type NOT IN ('ORDER MERGE', 'SPLIT') AS branch_edge
                FROM relations
                UNION ALL
                SELECT parent_id, child_id, true FROM return_edges
            ) e
            JOIN linnworks.orders f ON f.linnworks_order_id = e.from_id
            JOIN linnworks.orders t ON t.linnworks_order_id = e.to_id
            LEFT JOIN evidence ev ON ev.node_id = e.to_id
            GROUP BY e.from_id, e.to_id, ev.own_class
        ),
        range_references AS (
            SELECT DISTINCT o.reference
            FROM shopwired.orders o
            WHERE o.order_placed_at >= placed_from AND o.order_placed_at < placed_before
        ),
        sales AS (
            SELECT s.external_id, s.reference
            FROM (
                SELECT DISTINCT ON (o.reference) o.external_id, o.reference, o.order_placed_at
                FROM shopwired.orders o
                JOIN range_references rr ON rr.reference = o.reference
                ORDER BY o.reference,
                         CASE WHEN o.lifecycle_status IN ('cancelled', 'refunded') THEN 1 ELSE 0 END,
                         o.external_id DESC
            ) s
            WHERE s.order_placed_at >= placed_from AND s.order_placed_at < placed_before
        ),
        by_secondary_reference AS (
            SELECT s.external_id AS sale_id, lo.linnworks_order_id
            FROM sales s
            JOIN shopwired.orders o ON o.reference = s.reference
            JOIN linnworks.orders lo ON lo.secondary_reference = o.external_id::text
            WHERE lo.secondary_reference IS DISTINCT FROM lo.reference_num
        ),
        matched AS (
            SELECT sale_id, linnworks_order_id FROM by_secondary_reference
            UNION
            SELECT s.external_id, lo.linnworks_order_id
            FROM sales s
            JOIN linnworks.orders lo ON lo.reference_num = 'A' || s.reference::text
            WHERE lo.secondary_reference IS NOT DISTINCT FROM lo.reference_num
                OR NOT EXISTS (SELECT 1 FROM shopwired.orders o WHERE o.external_id::text = lo.secondary_reference)
        ),
        seeds AS (
            SELECT
                m.sale_id,
                m.linnworks_order_id AS node_id,
                ev.own_class,
                ev.node_id IS NULL OR (ev.own_class IS NULL AND NOT ev.split_child) AS from_root
            FROM matched m
            LEFT JOIN evidence ev ON ev.node_id = m.linnworks_order_id
        ),
        walk (sale_id, node_id, reached_from_id, hops, from_root, branch_above, branch_here, branch_edge_in, path) AS (
            SELECT sale_id, node_id, NULL::uuid, 0, from_root, NULL::text, own_class, false, ARRAY[node_id]
            FROM seeds
            UNION ALL
            SELECT
                w.sale_id,
                e.to_id,
                w.node_id,
                w.hops + 1,
                w.from_root,
                w.branch_here,
                COALESCE(e.to_class, w.branch_here),
                e.branch_edge,
                w.path || e.to_id
            FROM walk w
            JOIN edges e ON e.from_id = w.node_id
            WHERE e.to_id <> ALL (w.path)
        ),
        seed_entries AS (
            SELECT s.sale_id, s.node_id, r.parent_id AS entry_id
            FROM seeds s
            JOIN relations r ON r.child_id = s.node_id AND r.link_type = 'SPLIT'
            UNION ALL
            SELECT s.sale_id, s.node_id, r.child_id
            FROM seeds s
            JOIN relations r ON r.parent_id = s.node_id AND r.link_type = 'ORDER MERGE'
        ),
        entered_seeds AS (
            SELECT DISTINCT se.sale_id, se.node_id
            FROM seed_entries se
            JOIN walk w ON w.sale_id = se.sale_id AND w.node_id = se.entry_id
            WHERE se.node_id <> ALL (w.path)
        ),
        kept AS (
            SELECT w.*
            FROM walk w
            WHERE NOT EXISTS (
                SELECT 1 FROM entered_seeds es WHERE es.sale_id = w.sale_id AND es.node_id = w.path[1]
            )
        ),
        reached AS (
            SELECT
                sale_id,
                node_id,
                bool_or(branch_above IS NULL) AS on_sale_path,
                count(DISTINCT branch_above) AS branch_classes,
                min(branch_above) AS branch_class,
                min(hops) FILTER (WHERE from_root AND branch_above IS NULL) AS sale_depth,
                min(hops) FILTER (WHERE from_root) AS root_depth,
                min(hops) FILTER (WHERE from_root AND branch_edge_in) AS evidence_depth
            FROM kept
            GROUP BY sale_id, node_id
        ),
        merge_parent AS (
            SELECT DISTINCT ON (r.child_id) r.child_id, r.parent_id
            FROM relations r
            LEFT JOIN linnworks.orders p ON p.linnworks_order_id = r.parent_id
            WHERE r.link_type = 'ORDER MERGE'
            ORDER BY r.child_id, p.linnworks_order_id IS NULL, p.num_order_id, r.parent_id
        ),
        split_parent AS (
            SELECT DISTINCT ON (r.child_id) r.child_id, r.parent_id
            FROM relations r
            LEFT JOIN linnworks.orders p ON p.linnworks_order_id = r.parent_id
            WHERE r.link_type = 'SPLIT'
            ORDER BY r.child_id, p.linnworks_order_id IS NULL, p.num_order_id, r.parent_id
        ),
        classified AS (
            SELECT
                rc.*,
                mp.parent_id AS merge_parent_id,
                sp.parent_id AS split_parent_id,
                CASE
                    WHEN ev.merge_child THEN 'merge_source'
                    WHEN ev.own_class IS NOT NULL THEN 'evidence'
                    WHEN NOT rc.on_sale_path THEN 'inherited'
                    ELSE 'sale'
                END AS basis,
                CASE
                    WHEN ev.merge_child THEN 'merge_source'
                    WHEN ev.own_class IS NOT NULL THEN ev.own_class
                    WHEN NOT rc.on_sale_path AND rc.branch_classes = 1 THEN rc.branch_class
                    WHEN NOT rc.on_sale_path THEN 'unclassified'
                    WHEN ev.split_child THEN 'split'
                    WHEN m.linnworks_order_id IS NOT NULL THEN 'direct'
                    ELSE 'merged'
                END AS link_type
            FROM reached rc
            LEFT JOIN evidence ev ON ev.node_id = rc.node_id
            LEFT JOIN matched m ON m.sale_id = rc.sale_id AND m.linnworks_order_id = rc.node_id
            LEFT JOIN merge_parent mp ON mp.child_id = rc.node_id
            LEFT JOIN split_parent sp ON sp.child_id = rc.node_id
        ),
        reaching_parent AS (
            SELECT DISTINCT ON (w.sale_id, w.node_id) w.sale_id, w.node_id, w.reached_from_id
            FROM kept w
            JOIN classified c ON c.sale_id = w.sale_id AND c.node_id = w.node_id
            JOIN linnworks.orders p ON p.linnworks_order_id = w.reached_from_id
            WHERE (c.basis = 'evidence' AND w.branch_edge_in)
                OR c.basis = 'inherited'
                OR (c.link_type = 'merged' AND w.branch_above IS NULL)
            ORDER BY w.sale_id, w.node_id, w.from_root DESC, w.hops, p.num_order_id
        )
        SELECT
            c.sale_id,
            c.node_id,
            c.link_type,
            CASE
                WHEN c.link_type = 'direct' THEN 0
                WHEN c.basis = 'merge_source' THEN coalesce(c.sale_depth, c.root_depth)
                WHEN c.basis = 'evidence' THEN c.evidence_depth
                WHEN c.basis = 'inherited' THEN c.root_depth
                ELSE c.sale_depth
            END,
            CASE
                WHEN c.basis = 'merge_source' THEN c.merge_parent_id
                WHEN c.link_type = 'split' THEN c.split_parent_id
                WHEN c.link_type = 'direct' THEN NULL
                ELSE rp.reached_from_id
            END
        FROM classified c
        LEFT JOIN reaching_parent rp ON rp.sale_id = c.sale_id AND rp.node_id = c.node_id
        $function$
        SQL;

    private const string PREVIOUS_LINE_ITEMS = <<<'SQL'
        CREATE OR REPLACE FUNCTION catalog.shopwired_linnworks_order_line_items_between(placed_from timestamp with time zone, placed_before timestamp with time zone)
         RETURNS TABLE(shopwired_order_line_id uuid, linnworks_order_item_row_id uuid, stock_item_id text, quantity integer, despatch_unit_cost numeric)
         LANGUAGE sql
         STABLE SECURITY DEFINER
         SET search_path TO ''
        AS $function$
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
                         CASE WHEN o.lifecycle_status IN ('cancelled', 'refunded') THEN 1 ELSE 0 END,
                         o.external_id DESC
            ) s
            WHERE s.order_placed_at >= placed_from AND s.order_placed_at < placed_before
        ),
        line AS (
            SELECT op.id, op.order_external_id, op.sku
            FROM sales s
            JOIN shopwired.order_products_resolved op ON op.order_external_id = s.external_id
        ),
        stock_item AS (
            SELECT lower(stock_item_id) AS stock_item_id, array_agg(item_number) AS item_numbers
            FROM linnworks.stock_items
            GROUP BY lower(stock_item_id)
        ),
        matched AS (
            SELECT l.id AS shopwired_order_line_id, c.row_id, lower(c.stock_item_id::text) AS stock_item_id, c.quantity, c.despatch_unit_cost
            FROM line l
            JOIN catalog.shopwired_linnworks_related_orders_between(placed_from, placed_before) r
                ON r.shopwired_order_external_id = l.order_external_id
                AND r.link_type IN ('direct', 'split', 'merged')
            JOIN linnworks.order_item_costs c ON c.linnworks_order_id = r.linnworks_order_id
            LEFT JOIN stock_item si ON si.stock_item_id = lower(c.stock_item_id::text)
            WHERE l.sku <> ''
                AND (l.sku IN (c.sku, c.channel_sku, c.item_number) OR l.sku = ANY (si.item_numbers))
        )
        SELECT l.id, m.row_id, m.stock_item_id, m.quantity, m.despatch_unit_cost
        FROM line l
        LEFT JOIN matched m ON m.shopwired_order_line_id = l.id
        $function$
        SQL;

    private const string PREVIOUS_ORDER_LINES = <<<'SQL'
        CREATE OR REPLACE FUNCTION catalog.shopwired_linnworks_order_lines_between(placed_from timestamp with time zone, placed_before timestamp with time zone)
         RETURNS TABLE(shopwired_order_line_id uuid, despatch_unit_cost numeric, stock_item_id text)
         LANGUAGE sql
         STABLE SECURITY DEFINER
         SET search_path TO ''
        AS $function$
        SELECT
            i.shopwired_order_line_id,
            sum(i.despatch_unit_cost * i.quantity) FILTER (WHERE i.despatch_unit_cost IS NOT NULL AND i.quantity > 0)
                / NULLIF(sum(i.quantity) FILTER (WHERE i.despatch_unit_cost IS NOT NULL AND i.quantity > 0), 0),
            CASE WHEN count(DISTINCT i.stock_item_id) = 1 THEN min(i.stock_item_id) END
        FROM catalog.shopwired_linnworks_order_line_items_between(placed_from, placed_before) i
        GROUP BY i.shopwired_order_line_id
        $function$
        SQL;

    private const string PREVIOUS_LINE_COSTS = <<<'SQL'
        CREATE OR REPLACE FUNCTION catalog.order_line_costs_between(placed_from timestamp with time zone, placed_before timestamp with time zone)
         RETURNS TABLE(shopwired_order_line_id uuid, unit_cost numeric, cost_source text)
         LANGUAGE sql
         STABLE SECURITY DEFINER
         SET search_path TO ''
        AS $function$
        WITH
        line AS (
            SELECT op.id, op.sku
            FROM shopwired.orders o
            JOIN shopwired.order_products_resolved op ON op.order_id = o.id
            WHERE o.order_placed_at >= placed_from AND o.order_placed_at < placed_before
        ),
        default_supplier_cost AS (
            SELECT DISTINCT ON (lower(stock_item_id))
                lower(stock_item_id) AS stock_item_id,
                CASE
                    WHEN purchase_price > 0 AND coalesce(nullif(supplier_currency, ''), 'GBP') = 'GBP'
                        THEN purchase_price
                END AS unit_cost
            FROM linnworks.stock_item_suppliers
            WHERE is_default
            ORDER BY lower(stock_item_id), supplier_id, updated_at DESC, id
        ),
        sku_stock_item AS (
            SELECT item_number, min(lower(stock_item_id)) AS stock_item_id
            FROM linnworks.stock_items
            WHERE item_number <> ''
            GROUP BY item_number
            HAVING count(DISTINCT lower(stock_item_id)) = 1
        ),
        costed AS (
            SELECT
                l.*,
                CASE WHEN l.sku <> '1005684' THEN lk.despatch_unit_cost END AS despatch_cost,
                CASE WHEN l.sku <> '1005684' THEN coalesce(linked.unit_cost, by_sku.unit_cost) END AS supplier_cost
            FROM line l
            LEFT JOIN catalog.shopwired_linnworks_order_lines_between(placed_from, placed_before) lk
                ON lk.shopwired_order_line_id = l.id
            LEFT JOIN default_supplier_cost linked ON linked.stock_item_id = lk.stock_item_id
            LEFT JOIN sku_stock_item ssi ON lk.stock_item_id IS NULL AND ssi.item_number = l.sku
            LEFT JOIN default_supplier_cost by_sku ON by_sku.stock_item_id = ssi.stock_item_id
        )
        SELECT
            id AS shopwired_order_line_id,
            coalesce(despatch_cost, supplier_cost) AS unit_cost,
            CASE
                WHEN sku = '1005684' THEN 'custom_product'
                WHEN despatch_cost IS NOT NULL THEN 'linnworks_despatch'
                WHEN supplier_cost IS NOT NULL THEN 'default_supplier'
            END AS cost_source
        FROM costed
        $function$
        SQL;

    private const string PREVIOUS_ADJUSTMENTS = <<<'SQL'
        CREATE OR REPLACE FUNCTION catalog.product_profit_line_adjustments_between(placed_from timestamp with time zone, placed_before timestamp with time zone)
         RETURNS TABLE(shopwired_order_line_id uuid, returned_units integer, refunds numeric)
         LANGUAGE sql
         STABLE SECURITY DEFINER
         SET search_path TO ''
        AS $function$
        WITH
        pair AS MATERIALIZED (
            SELECT
                p.shopwired_order_line_id,
                p.linnworks_order_item_row_id AS row_id,
                op.quantity,
                coalesce(op.vat_rate, oi.tax_rate, 0) AS vat_rate,
                sum(op.quantity) OVER item_lines AS item_line_quantity,
                count(*) OVER item_lines AS item_line_count,
                coalesce(sum(op.quantity) OVER earlier_item_lines, 0) AS earlier_line_quantity
            FROM catalog.shopwired_linnworks_order_line_items_between(placed_from, placed_before) p
            JOIN shopwired.order_products_resolved op ON op.id = p.shopwired_order_line_id
            LEFT JOIN linnworks.order_items oi ON oi.row_id = p.linnworks_order_item_row_id
            WHERE p.linnworks_order_item_row_id IS NOT NULL
            WINDOW
                item_lines AS (PARTITION BY p.linnworks_order_item_row_id),
                earlier_item_lines AS (
                    PARTITION BY p.linnworks_order_item_row_id ORDER BY p.shopwired_order_line_id
                    ROWS BETWEEN UNBOUNDED PRECEDING AND 1 PRECEDING
                )
        ),
        counted_return AS (
            SELECT rt.fk_order_item_row_id AS row_id, rt.return_qty, rt.fk_refund_row_id
            FROM linnworks.order_returns rt
            WHERE rt.actioned
                AND NOT rt.b_logical_delete
                AND rt.row_type IN ('RETURN', 'RETURNREFUND', 'EXCHANGE', '0', '1')
        ),
        item_return AS (
            SELECT rt.row_id, sum(rt.return_qty) AS units
            FROM counted_return rt
            WHERE rt.row_id IN (SELECT row_id FROM pair)
            GROUP BY rt.row_id
        ),
        item_refund AS (
            SELECT rf.fk_order_item_id AS row_id, sum(rf.amount) AS amount
            FROM linnworks.order_refunds rf
            WHERE rf.actioned
                AND rf.fk_order_item_id IN (SELECT row_id FROM pair)
                AND NOT EXISTS (SELECT 1 FROM counted_return rt WHERE rt.fk_refund_row_id = rf.pk_refund_row_id)
            GROUP BY rf.fk_order_item_id
        ),
        share AS (
            SELECT
                p.shopwired_order_line_id,
                p.quantity,
                least(p.quantity, greatest(0, coalesce(rt.units, 0) - p.earlier_line_quantity)) AS returned_units,
                coalesce(rf.amount, 0)
                    * CASE
                        WHEN p.item_line_quantity > 0 THEN p.quantity::numeric / p.item_line_quantity
                        ELSE 1.0 / p.item_line_count
                    END
                    / (1 + p.vat_rate / 100) AS refunds
            FROM pair p
            LEFT JOIN item_return rt ON rt.row_id = p.row_id
            LEFT JOIN item_refund rf ON rf.row_id = p.row_id
            WHERE rt.row_id IS NOT NULL OR rf.row_id IS NOT NULL
        )
        SELECT shopwired_order_line_id, least(max(quantity), sum(returned_units))::integer, sum(refunds)
        FROM share
        GROUP BY shopwired_order_line_id
        $function$
        SQL;

    public function up(): void
    {
        // intentional: the line items gain tax_rate, and a function's result columns change only by dropping it.
        DB::statement('DROP FUNCTION ' . self::LINE_ITEMS);

        foreach ([
            self::CREATE_RELATED_ORDERS,
            self::CREATE_LINE_ITEMS,
            self::CREATE_LINE_FIGURES,
            self::CREATE_ORDER_LINES,
            self::CREATE_LINE_COSTS,
            self::CREATE_ADJUSTMENTS,
            self::CREATE_DAILY,
        ] as $sql) {
            DB::statement($this->withBusinessValues($sql));
        }

        foreach ([self::LINE_ITEMS, self::LINE_FIGURES] as $function) {
            DB::statement('ALTER FUNCTION ' . $function . ' OWNER TO postgres');
            DB::statement('REVOKE ALL ON FUNCTION ' . $function . ' FROM PUBLIC, anon');
            DB::statement('GRANT EXECUTE ON FUNCTION ' . $function . ' TO authenticated, service_role');
        }

        // intentional: per-SKU profit is staff-only, as catalog.product_profit_sale_lines is, so authenticated gets no EXECUTE.
        DB::statement('ALTER FUNCTION ' . self::DAILY . ' OWNER TO postgres');
        DB::statement('REVOKE ALL ON FUNCTION ' . self::DAILY . ' FROM PUBLIC, anon, authenticated');
        DB::statement('GRANT EXECUTE ON FUNCTION ' . self::DAILY . ' TO service_role');

        DB::statement(<<<'SQL'
            COMMENT ON FUNCTION catalog.product_profit_line_figures_between(timestamptz, timestamptz) IS
                'One row per ShopWired sale line placed in the range: its Linnworks despatch cost and stock item, its unit cost and where that came from, and its returned units and refunds. The one home of the product profit line cost and adjustment logic.'
            SQL);
        DB::statement(<<<'SQL'
            COMMENT ON FUNCTION catalog.product_profit_daily_between(timestamptz, timestamptz) IS
                'The product profit report''s line figures summed per live SKU (through catalog.sku_aliases), payment type and London day placed.'
            SQL);
    }

    public function down(): void
    {
        DB::statement('DROP FUNCTION ' . self::LINE_ITEMS);

        foreach ([
            self::PREVIOUS_RELATED_ORDERS,
            self::PREVIOUS_LINE_ITEMS,
            self::PREVIOUS_ORDER_LINES,
            self::PREVIOUS_LINE_COSTS,
            self::PREVIOUS_ADJUSTMENTS,
        ] as $sql) {
            DB::statement($sql);
        }

        DB::statement('ALTER FUNCTION ' . self::LINE_ITEMS . ' OWNER TO postgres');
        DB::statement('REVOKE ALL ON FUNCTION ' . self::LINE_ITEMS . ' FROM PUBLIC, anon');
        DB::statement('GRANT EXECUTE ON FUNCTION ' . self::LINE_ITEMS . ' TO authenticated, service_role');

        DB::statement('DROP FUNCTION ' . self::DAILY);
        DB::statement('DROP FUNCTION ' . self::LINE_FIGURES);
    }

    /** The SQL with each {NAME} replaced by the quoted value, or comma-separated quoted values, of the constant above. */
    private function withBusinessValues(string $sql): string
    {
        $values = [
            'BUSINESS_TIMEZONE' => self::BUSINESS_TIMEZONE,
            'MERGE_LINK_TYPE' => self::MERGE_LINK_TYPE,
            'SPLIT_LINK_TYPE' => self::SPLIT_LINK_TYPE,
            'NON_REPLACEMENT_RETURN_ROW_TYPES' => self::NON_REPLACEMENT_RETURN_ROW_TYPES,
            'COUNTED_RETURN_ROW_TYPES' => self::COUNTED_RETURN_ROW_TYPES,
            'CUSTOM_PRODUCT_SKU' => self::CUSTOM_PRODUCT_SKU,
            'COST_CURRENCY' => self::COST_CURRENCY,
            'CUSTOM_PRODUCT_COST_SOURCE' => self::CUSTOM_PRODUCT_COST_SOURCE,
            'DESPATCH_COST_SOURCE' => self::DESPATCH_COST_SOURCE,
            'SUPPLIER_COST_SOURCE' => self::SUPPLIER_COST_SOURCE,
        ];
        $replacements = [];
        foreach ($values as $name => $value) {
            $quoted = array_map(static fn(string $v): string => "'" . str_replace("'", "''", $v) . "'", (array) $value);
            $replacements['{' . $name . '}'] = implode(', ', $quoted);
        }

        $sql = strtr($sql, $replacements);

        if (preg_match('/\{[A-Z_]+\}/', $sql, $unknown) === 1) {
            throw new LogicException("Unknown business value {$unknown[0]} in the product profit SQL");
        }

        return $sql;
    }
};

<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Classifies every related Linnworks order from evidence, walking from the ShopWired orders placed in a
 * half-open range; the view becomes its unbounded wrapper.
 * Lists orders reached by reference, Linnworks order relations or return records; a listed order may hold
 * none of the sale's lines (2026_12_03_200000_create_catalog_shopwired_linnworks_related_orders_view.php).
 */
return new class extends Migration {
    private const string FUNCTION = 'catalog.shopwired_linnworks_related_orders_between(timestamptz, timestamptz)';

    public function up(): void
    {
        // intentional: references compare as text — channel orders hold non-numeric or out-of-range values.
        // intentional: edges is MATERIALIZED — inlined into the recursive term it re-joins every relation and return row per hop.
        // intentional: deduplication covers only references with a copy in range and the secondary-reference exclusion
        // checks every ShopWired order, so ranged rows equal the view's rows for those orders.
        DB::statement(<<<'SQL'
            CREATE FUNCTION catalog.shopwired_linnworks_related_orders_between(placed_from timestamptz, placed_before timestamptz)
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
            AS $fn$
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
                    WHEN c.basis = 'merge_source' THEN CASE WHEN c.on_sale_path THEN c.sale_depth ELSE c.root_depth END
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
            SQL);

        DB::statement('ALTER FUNCTION ' . self::FUNCTION . ' OWNER TO postgres');
        DB::statement('REVOKE ALL ON FUNCTION ' . self::FUNCTION . ' FROM PUBLIC, anon');
        DB::statement('GRANT EXECUTE ON FUNCTION ' . self::FUNCTION . ' TO authenticated, service_role');

        DB::statement(<<<'SQL'
            CREATE OR REPLACE VIEW catalog.shopwired_linnworks_related_orders AS
            SELECT shopwired_order_external_id, linnworks_order_id, link_type, depth, parent_linnworks_order_id
            FROM catalog.shopwired_linnworks_related_orders_between('-infinity', 'infinity')
            SQL);

        DB::statement(<<<'SQL'
            COMMENT ON VIEW catalog.shopwired_linnworks_related_orders IS
            'Each surviving ShopWired order paired with every related Linnworks order: reference matches, then every '
            'Linnworks order relation and resend, exchange or unknown-type return record followed forward. A listed '
            'Linnworks order is related to the ShopWired order, not proven to hold its lines; line ownership comes from '
            'line matching. link_type, from evidence only: direct, split, merged (candidate orders that may hold the '
            'sale''s despatched lines), merge_source (merged away), resend, exchange, unclassified (no evidence names '
            'a class, or the evidence conflicts). depth: fewest hops from a root original, NULL when the path back '
            'passes through an order not yet synced. Wraps catalog.shopwired_linnworks_related_orders_between. See ADR 0025.'
            SQL);
    }

    public function down(): void
    {
        DB::statement(<<<'SQL'
            CREATE OR REPLACE VIEW catalog.shopwired_linnworks_related_orders AS
            WITH RECURSIVE
            relations AS (
                SELECT parent_linnworks_order_id AS parent_id, child_linnworks_order_id AS child_id, link_type
                FROM linnworks.order_relations
                WHERE link_type IN ('SPLIT', 'ORDER MERGE', 'Order item resend', 'Order item exchange')
            ),
            edges AS (
                SELECT
                    CASE WHEN r.link_type = 'ORDER MERGE' THEN r.child_id ELSE r.parent_id END AS from_id,
                    CASE WHEN r.link_type = 'ORDER MERGE' THEN r.parent_id ELSE r.child_id END AS to_id,
                    CASE r.link_type
                        WHEN 'Order item resend' THEN 'resend'
                        WHEN 'Order item exchange' THEN 'exchange'
                    END AS branch_type
                FROM relations r
                JOIN linnworks.orders p ON p.linnworks_order_id = r.parent_id
                JOIN linnworks.orders c ON c.linnworks_order_id = r.child_id
            ),
            by_secondary_reference AS (
                SELECT s.external_id AS shopwired_order_external_id, lo.linnworks_order_id
                FROM shopwired.orders_deduplicated s
                JOIN shopwired.orders o ON o.reference = s.reference
                JOIN linnworks.orders lo ON lo.secondary_reference = o.external_id::text
                WHERE lo.secondary_reference IS DISTINCT FROM lo.reference_num
            ),
            matched AS (
                SELECT shopwired_order_external_id, linnworks_order_id FROM by_secondary_reference
                UNION
                SELECT s.external_id, lo.linnworks_order_id
                FROM shopwired.orders_deduplicated s
                JOIN linnworks.orders lo ON lo.reference_num = 'A' || s.reference::text
                WHERE NOT EXISTS (
                    SELECT 1 FROM by_secondary_reference b WHERE b.linnworks_order_id = lo.linnworks_order_id
                )
            ),
            walk (shopwired_order_external_id, node_id, reached_from_id, hops, from_root, branch_type, path) AS (
                SELECT
                    m.shopwired_order_external_id,
                    m.linnworks_order_id,
                    NULL::uuid,
                    0,
                    NOT EXISTS (
                        SELECT 1 FROM relations r WHERE r.link_type = 'SPLIT' AND r.child_id = m.linnworks_order_id
                    ),
                    NULL::text,
                    ARRAY[m.linnworks_order_id]
                FROM matched m
                UNION ALL
                SELECT
                    w.shopwired_order_external_id,
                    e.to_id,
                    w.node_id,
                    w.hops + 1,
                    w.from_root,
                    COALESCE(w.branch_type, e.branch_type),
                    w.path || e.to_id
                FROM walk w
                JOIN edges e ON e.from_id = w.node_id
                WHERE e.to_id <> ALL (w.path)
            ),
            reached AS (
                SELECT
                    shopwired_order_external_id,
                    node_id,
                    bool_or(branch_type IS NULL) AS on_sale_path,
                    CASE WHEN bool_or(branch_type = 'resend') THEN 'resend' ELSE 'exchange' END AS branch_kind,
                    min(hops) FILTER (WHERE from_root AND branch_type IS NULL) AS sale_depth,
                    min(hops) FILTER (WHERE from_root AND branch_type IS NOT NULL) AS any_branch_depth
                FROM walk
                GROUP BY shopwired_order_external_id, node_id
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
                        WHEN mp.child_id IS NOT NULL THEN 'merge_source'
                        WHEN NOT rc.on_sale_path THEN rc.branch_kind
                        WHEN m.linnworks_order_id IS NOT NULL AND sp.child_id IS NULL THEN 'direct'
                        WHEN m.linnworks_order_id IS NOT NULL THEN 'split'
                        ELSE 'merged'
                    END AS link_type
                FROM reached rc
                LEFT JOIN matched m
                    ON m.shopwired_order_external_id = rc.shopwired_order_external_id
                    AND m.linnworks_order_id = rc.node_id
                LEFT JOIN merge_parent mp ON mp.child_id = rc.node_id
                LEFT JOIN split_parent sp ON sp.child_id = rc.node_id
            ),
            branch_depth AS (
                SELECT w.shopwired_order_external_id, w.node_id, min(w.hops) AS depth
                FROM walk w
                JOIN classified c
                    ON c.shopwired_order_external_id = w.shopwired_order_external_id
                    AND c.node_id = w.node_id
                WHERE c.link_type IN ('resend', 'exchange') AND w.from_root AND w.branch_type = c.link_type
                GROUP BY w.shopwired_order_external_id, w.node_id
            ),
            reaching_parent AS (
                SELECT DISTINCT ON (w.shopwired_order_external_id, w.node_id)
                    w.shopwired_order_external_id, w.node_id, w.reached_from_id
                FROM walk w
                JOIN classified c
                    ON c.shopwired_order_external_id = w.shopwired_order_external_id
                    AND c.node_id = w.node_id
                JOIN linnworks.orders p ON p.linnworks_order_id = w.reached_from_id
                WHERE (c.link_type = 'merged' AND w.branch_type IS NULL)
                    OR (c.link_type IN ('resend', 'exchange') AND w.branch_type = c.link_type)
                ORDER BY w.shopwired_order_external_id, w.node_id, w.from_root DESC, w.hops, p.num_order_id
            )
            SELECT
                c.shopwired_order_external_id,
                c.node_id AS linnworks_order_id,
                c.link_type,
                CASE
                    WHEN c.link_type = 'merge_source' AND c.on_sale_path THEN c.sale_depth
                    WHEN c.link_type = 'merge_source' THEN c.any_branch_depth
                    WHEN c.link_type IN ('resend', 'exchange') THEN bd.depth
                    ELSE c.sale_depth
                END AS depth,
                CASE c.link_type
                    WHEN 'merge_source' THEN c.merge_parent_id
                    WHEN 'split' THEN c.split_parent_id
                    WHEN 'direct' THEN NULL
                    ELSE rp.reached_from_id
                END AS parent_linnworks_order_id
            FROM classified c
            LEFT JOIN branch_depth bd
                ON bd.shopwired_order_external_id = c.shopwired_order_external_id
                AND bd.node_id = c.node_id
            LEFT JOIN reaching_parent rp
                ON rp.shopwired_order_external_id = c.shopwired_order_external_id
                AND rp.node_id = c.node_id
            SQL);

        DB::statement(<<<'SQL'
            COMMENT ON VIEW catalog.shopwired_linnworks_related_orders IS
            'Each surviving ShopWired order paired with every related Linnworks order: reference matches, then every '
            'split, merge, resend and exchange relation followed forward. A listed Linnworks order is related to the '
            'ShopWired order, not proven to hold its lines; line ownership comes from line matching. '
            'link_type: direct, split, merged (candidate orders that may hold the sale''s despatched lines), '
            'merge_source (merged away), resend, exchange. depth: fewest relation hops from a root original, '
            'NULL when the path back passes through an order not yet synced. See ADR 0025.'
            SQL);

        DB::statement('DROP FUNCTION ' . self::FUNCTION);
    }
};

<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Bounds catalog.shopwired_linnworks_related_orders_between's relation walk to the range: it collects the Linnworks
 * orders reachable from the range's seed orders first, then builds relations, return edges, evidence and edges only
 * from the relation and return rows that touch them, instead of over the whole Linnworks history. Rows are unchanged:
 * the walk, the evidence, the merge and split parents and the seed entries only ever read rows touching a reachable
 * order. Also gives the planner a twelve-month row estimate for every ranged function under the profit report.
 *
 * @see 2026_12_05_200000_create_catalog_shopwired_linnworks_related_orders_between_function
 */
return new class extends Migration {
    private const string FUNCTION = 'catalog.shopwired_linnworks_related_orders_between(timestamptz, timestamptz)';

    /**
     * Rows each ranged function returns for a twelve-month range, an order-of-magnitude planner estimate: the default of
     * 1000 sits far below a year's lines, which steered joins on these results to nested loops.
     */
    private const int TWELVE_MONTH_ROWS = 50_000;

    /** Postgres's estimate for a set-returning function declared without ROWS, which down() restores. */
    private const int DEFAULT_ROWS = 1_000;

    private const array RANGED_FUNCTIONS = [
        self::FUNCTION,
        'catalog.shopwired_linnworks_order_line_items_between(timestamptz, timestamptz)',
        'catalog.shopwired_linnworks_order_lines_between(timestamptz, timestamptz)',
        'catalog.order_line_costs_between(timestamptz, timestamptz)',
        'catalog.product_profit_line_adjustments_between(timestamptz, timestamptz)',
    ];

    /** The Linnworks relation link type whose walk edge runs child to parent; every other link type runs parent to child. */
    private const string MERGE_LINK_TYPE = "'ORDER MERGE'";

    /** Return row types that make no follow-on order: plain returns, refunds and bookings. */
    private const string NON_EDGE_RETURN_TYPES = "'0', 'RETURN', 'RETURNBOOKING', 'RETURNREFUND', 'EXCHANGEBOOKING'";

    /** Return row types, numeric code and name, that make a resend and an exchange; any other edge row is unknown. */
    private const string RESEND_RETURN_TYPES = "'2', 'RESEND'";

    private const string EXCHANGE_RETURN_TYPES = "'1', 'EXCHANGE'";

    private const string SEED_MATCHING = <<<'SQL'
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
        )
        SQL;

    private const string CLASSIFICATION = <<<'SQL'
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
        )
        SQL;

    private const string WALK = <<<'SQL'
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
        SQL;

    /** The unbounded relations and return_edges CTEs the function read before this migration. */
    private const string PREVIOUS_RELATIONS = <<<'SQL'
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
        )
        SQL;

    public function up(): void
    {
        $merge = self::MERGE_LINK_TYPE;
        $nonEdgeTypes = self::NON_EDGE_RETURN_TYPES;
        $resendTypes = self::RESEND_RETURN_TYPES;
        $exchangeTypes = self::EXCHANGE_RETURN_TYPES;
        // Return rows that make a follow-on order: live, naming a new order, and not a plain return or a booking.
        $returnRows = "NOT rt.b_logical_delete AND rt.fk_new_order_id IS NOT NULL AND rt.row_type NOT IN ({$nonEdgeTypes})";
        $returnKind = "CASE WHEN rt.row_type IN ({$resendTypes}) THEN 'resend' "
            . "WHEN rt.row_type IN ({$exchangeTypes}) THEN 'exchange' ELSE 'unknown' END";

        // intentional: reach follows the walk's edge directions without the walk's linnworks.orders join, so it is a
        // superset of the orders the walk reaches; every row the body reads touches one of them.
        // intentional: relations and return_edges keep each source row's id so UNION drops only the row read twice.
        $this->replaceFunction(self::SEED_MATCHING . ",\n" . <<<SQL
            reach (node_id) AS (
                SELECT linnworks_order_id FROM matched
                UNION
                SELECT step.to_id
                FROM reach
                CROSS JOIN LATERAL (
                    SELECT r.child_linnworks_order_id
                    FROM linnworks.order_relations r
                    WHERE r.parent_linnworks_order_id = reach.node_id AND r.link_type IS DISTINCT FROM {$merge}
                    UNION ALL
                    SELECT r.parent_linnworks_order_id
                    FROM linnworks.order_relations r
                    WHERE r.child_linnworks_order_id = reach.node_id AND r.link_type = {$merge}
                    UNION ALL
                    SELECT rt.fk_new_order_id
                    FROM linnworks.order_returns rt
                    WHERE rt.fk_order_id = reach.node_id AND {$returnRows}
                ) step (to_id)
            ),
            relations AS (
                SELECT r.id, r.parent_linnworks_order_id AS parent_id, r.child_linnworks_order_id AS child_id, r.link_type::text AS link_type
                FROM reach
                JOIN linnworks.order_relations r ON r.parent_linnworks_order_id = reach.node_id
                UNION
                SELECT r.id, r.parent_linnworks_order_id, r.child_linnworks_order_id, r.link_type::text
                FROM reach
                JOIN linnworks.order_relations r ON r.child_linnworks_order_id = reach.node_id
            ),
            return_edges AS (
                SELECT rt.id, rt.fk_order_id AS parent_id, rt.fk_new_order_id AS child_id, {$returnKind} AS kind
                FROM reach
                JOIN linnworks.order_returns rt ON rt.fk_order_id = reach.node_id
                WHERE {$returnRows}
                UNION
                SELECT rt.id, rt.fk_order_id, rt.fk_new_order_id, {$returnKind}
                FROM reach
                JOIN linnworks.order_returns rt ON rt.fk_new_order_id = reach.node_id
                WHERE {$returnRows}
            ),
            SQL . self::CLASSIFICATION . ",\n" . self::WALK);

        $this->setRows(self::TWELVE_MONTH_ROWS);
    }

    public function down(): void
    {
        $this->replaceFunction(
            self::PREVIOUS_RELATIONS . ",\n" . self::CLASSIFICATION . ",\n" . self::SEED_MATCHING . ",\n" . self::WALK,
        );

        $this->setRows(self::DEFAULT_ROWS);
    }

    private function replaceFunction(string $ctes): void
    {
        // intentional: references compare as text — channel orders hold non-numeric or out-of-range values.
        // intentional: edges is MATERIALIZED — inlined into the recursive term it re-joins every relation and return row per hop.
        DB::statement(<<<SQL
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
            AS \$fn\$
            WITH RECURSIVE
            {$ctes}
            \$fn\$
            SQL);
    }

    private function setRows(int $rows): void
    {
        foreach (self::RANGED_FUNCTIONS as $function) {
            DB::statement('ALTER FUNCTION ' . $function . ' ROWS ' . $rows);
        }
    }
};

<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Pairs each surviving ShopWired order with every related Linnworks order.
 *
 * A listed order may hold none of the sale's lines (a merged order can hold other orders' lines), so
 * consumers attribute a line only by SKU matching; `link_type` and `depth` only narrow candidates. No
 * line-proven link is possible: no synced Linnworks data carries line lineage (`parent_item_id` is the
 * composite parent in the same order, and line dates restart per order). Revisit if Linnworks keeps
 * an order line's RowId across a merge or split, or exposes line-level relation data.
 */
return new class extends Migration {
    public function up(): void
    {
        // intentional: references compare as text — channel orders hold non-numeric or out-of-range values.
        // intentional: the walk's per-path cycle check, not UNION dedupe, ends it — depth makes every lap a new row.
        DB::statement(<<<'SQL'
            CREATE VIEW catalog.shopwired_linnworks_related_orders AS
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
    }

    public function down(): void
    {
        DB::statement('DROP VIEW IF EXISTS catalog.shopwired_linnworks_related_orders');
    }
};

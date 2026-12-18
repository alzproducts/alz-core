<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Exchanges stand, and a return refunded only in part stays a sale at a lower price: the profit report's returned
 * units leave out EXCHANGE returns and returns whose linked refunds fall short of the returned units' share of the
 * line's sale value including VAT, and those partial refunds are deducted as refunds instead.
 *
 * @see 2026_12_07_200000_create_catalog_product_profit_line_adjustments_between_function
 */
return new class extends Migration {
    /** Linnworks return row types that take units out of a sale: RETURN, RETURNREFUND and the numeric return code 0. */
    private const string COUNTED_RETURN_TYPES = "'RETURN', 'RETURNREFUND', '0'";

    /** The row types counted before this migration, which also took exchanges (EXCHANGE and its numeric code 1) out. */
    private const string PREVIOUS_COUNTED_RETURN_TYPES = "'RETURN', 'RETURNREFUND', 'EXCHANGE', '0', '1'";

    /**
     * Pounds per returned unit a linked refund may fall short of the units' share of the sale value and still count
     * as a full refund: the share is re-grossed from the stored net total, which can overshoot the price charged by a
     * penny (a 9.99 line stored as 8.33 net re-grosses to 9.996).
     */
    private const string FULL_REFUND_TOLERANCE_PER_UNIT = '0.01';

    public function up(): void
    {
        $countedTypes = self::COUNTED_RETURN_TYPES;
        $tolerance = self::FULL_REFUND_TOLERANCE_PER_UNIT;

        // intentional: a Linnworks line matched by several ShopWired lines shares its returned units out in line id
        // order, each line taking up to its quantity, and its refunds in proportion to quantity. A return is compared
        // with its returned units' share of the Linnworks line's matched sale value including VAT; returns sharing one
        // refund are compared together, and only with linked refunds on the same Linnworks line, the ones item_refund
        // can deduct; a return whose refund sits elsewhere counts as having no linked refund.
        DB::statement(<<<SQL
            CREATE OR REPLACE FUNCTION catalog.product_profit_line_adjustments_between(placed_from timestamptz, placed_before timestamptz)
            RETURNS TABLE (
                shopwired_order_line_id uuid,
                returned_units integer,
                refunds numeric
            )
            LANGUAGE sql
            STABLE
            SECURITY DEFINER
            SET search_path = ''
            AS \$fn\$
            WITH
            pair AS MATERIALIZED (
                SELECT
                    p.shopwired_order_line_id,
                    p.linnworks_order_item_row_id AS row_id,
                    op.quantity,
                    op.total,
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
            item_unit_value AS (
                SELECT p.row_id, sum(p.total * (1 + p.vat_rate / 100)) / NULLIF(sum(p.quantity), 0) AS gross_unit_value
                FROM pair p
                GROUP BY p.row_id
            ),
            counted_return AS (
                SELECT rt.fk_order_item_row_id AS row_id, rt.fk_refund_row_id, sum(rt.return_qty) AS units
                FROM linnworks.order_returns rt
                WHERE rt.actioned
                    AND NOT rt.b_logical_delete
                    AND rt.row_type IN ({$countedTypes})
                    AND rt.fk_order_item_row_id IN (SELECT row_id FROM pair)
                GROUP BY rt.fk_order_item_row_id, rt.fk_refund_row_id
            ),
            judged_return AS (
                SELECT
                    rt.row_id,
                    rt.fk_refund_row_id,
                    rt.units,
                    rf.amount IS NOT NULL
                        AND rf.amount + rt.units * {$tolerance} < rt.units * v.gross_unit_value AS partly_refunded
                FROM counted_return rt
                LEFT JOIN item_unit_value v ON v.row_id = rt.row_id
                LEFT JOIN LATERAL (
                    SELECT sum(rf.amount) AS amount
                    FROM linnworks.order_refunds rf
                    WHERE rf.actioned AND rf.pk_refund_row_id = rt.fk_refund_row_id AND rf.fk_order_item_id = rt.row_id
                ) rf ON true
            ),
            item_return AS (
                SELECT rt.row_id, sum(rt.units) AS units
                FROM judged_return rt
                WHERE NOT rt.partly_refunded
                GROUP BY rt.row_id
            ),
            item_refund AS (
                SELECT rf.fk_order_item_id AS row_id, sum(rf.amount) AS amount
                FROM linnworks.order_refunds rf
                WHERE rf.actioned
                    AND rf.fk_order_item_id IN (SELECT row_id FROM pair)
                    AND NOT EXISTS (
                        SELECT 1 FROM judged_return rt
                        WHERE rt.fk_refund_row_id = rf.pk_refund_row_id AND NOT rt.partly_refunded
                    )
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
            \$fn\$
            SQL);

        DB::statement(<<<'SQL'
            COMMENT ON FUNCTION catalog.product_profit_line_adjustments_between(timestamptz, timestamptz) IS
            'One row per ShopWired line placed in range with an actioned Linnworks return or line refund on a matched '
            'Linnworks line. returned_units: units of actioned, undeleted RETURN, RETURNREFUND and 0 returns with no '
            'linked actioned refund on the line, or whose linked refunds reach, to within a penny a unit, the units'' '
            'share of the matched sale value including VAT, capped at the line quantity; exchanges (EXCHANGE, 1) stand. refunds (net of VAT at the '
            'line''s rate): actioned refunds on the Linnworks line except those linked to a return counted in '
            'returned_units.'
            SQL);
    }

    public function down(): void
    {
        $countedTypes = self::PREVIOUS_COUNTED_RETURN_TYPES;

        DB::statement(<<<SQL
            CREATE OR REPLACE FUNCTION catalog.product_profit_line_adjustments_between(placed_from timestamptz, placed_before timestamptz)
            RETURNS TABLE (
                shopwired_order_line_id uuid,
                returned_units integer,
                refunds numeric
            )
            LANGUAGE sql
            STABLE
            SECURITY DEFINER
            SET search_path = ''
            AS \$fn\$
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
                    AND rt.row_type IN ({$countedTypes})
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
            \$fn\$
            SQL);

        DB::statement(<<<'SQL'
            COMMENT ON FUNCTION catalog.product_profit_line_adjustments_between(timestamptz, timestamptz) IS
            'One row per ShopWired line placed in range with an actioned Linnworks return or line refund on a matched '
            'Linnworks line. returned_units: units of actioned, undeleted RETURN, RETURNREFUND, EXCHANGE, 0 and 1 '
            'returns, capped at the line quantity. refunds (net of VAT at the line''s rate): actioned refunds on the '
            'Linnworks line not linked to such a return.'
            SQL);
    }
};

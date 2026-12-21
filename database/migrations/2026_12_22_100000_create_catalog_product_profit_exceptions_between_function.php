<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Adds the product profit report's exceptions: the sale lines with no cost, or whose cost may be incomplete, and why.
 *
 * It reads the report's own cost, line-matching and related-order functions, so its uncosted lines are always the
 * report's lines without cost. Only the stock item fallback restates a rule of catalog.order_line_costs_between. An uncosted line has exactly one of the four no-cost
 * reasons; the unclassified reason stands alone or beside one.
 *
 * @see 2026_12_05_300000_create_catalog_order_lines_and_line_costs_between_functions
 * @see 2026_12_21_100001_update_catalog_shopwired_linnworks_order_lines_between_functions
 */
return new class extends Migration {
    /** catalog.order_line_costs_between's cost_source for the custom product SKU, which is never costed. */
    private const string CUSTOM_PRODUCT_COST_SOURCE = "'custom_product'";

    /** Related-order link type of a Linnworks order the sale's walk reached but could not classify. */
    private const string UNCLASSIFIED_LINK_TYPE = "'unclassified'";

    private const string CUSTOM_PRODUCT = "'custom_product'";

    private const string NO_LINNWORKS_ORDER = "'no_linnworks_order'";

    private const string NO_MATCHING_LINE = "'no_matching_line'";

    private const string NO_COST = "'no_cost'";

    private const string UNCLASSIFIED_RELATED_ORDER = "'unclassified_related_order'";

    private const string FUNCTION = 'catalog.product_profit_exceptions_between(timestamptz, timestamptz)';

    public function up(): void
    {
        $customProductSource = self::CUSTOM_PRODUCT_COST_SOURCE;
        $unclassified = self::UNCLASSIFIED_LINK_TYPE;
        $customProduct = self::CUSTOM_PRODUCT;
        $noLinnworksOrder = self::NO_LINNWORKS_ORDER;
        $noMatchingLine = self::NO_MATCHING_LINE;
        $noCost = self::NO_COST;
        $unclassifiedRelatedOrder = self::UNCLASSIFIED_RELATED_ORDER;

        // intentional: no related-order row is read as no matching Linnworks order. The one other cause is two matched
        // orders both split from and merged into each other, which the related-orders function drops for costing too.
        // intentional: fallback_sku is the cost function's fallback: a SKU held by several stock items has none.
        DB::statement(<<<SQL
            CREATE FUNCTION catalog.product_profit_exceptions_between(placed_from timestamptz, placed_before timestamptz)
            RETURNS TABLE (
                shopwired_order_line_id uuid,
                order_external_id integer,
                placed_at timestamptz,
                payment_type text,
                sku text,
                title text,
                quantity integer,
                net_sales numeric,
                reasons text[]
            )
            LANGUAGE sql
            STABLE
            SECURITY DEFINER
            SET search_path = ''
            AS \$fn\$
            WITH
            line_cost AS MATERIALIZED (
                SELECT c.shopwired_order_line_id AS line_id, c.unit_cost, c.cost_source
                FROM catalog.order_line_costs_between(placed_from, placed_before) c
            ),
            related_order AS MATERIALIZED (
                SELECT r.shopwired_order_external_id AS order_external_id, bool_or(r.link_type = {$unclassified}) AS has_unclassified
                FROM catalog.shopwired_linnworks_related_orders_between(placed_from, placed_before) r
                GROUP BY r.shopwired_order_external_id
            ),
            matched_line AS MATERIALIZED (
                SELECT DISTINCT i.shopwired_order_line_id AS line_id
                FROM catalog.shopwired_linnworks_order_line_items_between(placed_from, placed_before) i
                WHERE i.linnworks_order_item_row_id IS NOT NULL
            ),
            fallback_sku AS MATERIALIZED (
                SELECT si.item_number AS sku
                FROM linnworks.stock_items si
                WHERE si.item_number <> ''
                GROUP BY si.item_number
                HAVING count(DISTINCT lower(si.stock_item_id)) = 1
            )
            SELECT
                l.shopwired_order_line_id,
                l.order_external_id,
                l.placed_at,
                l.payment_type,
                l.sku,
                l.title,
                l.quantity,
                l.net_sales,
                array_remove(ARRAY[
                    CASE
                        WHEN c.unit_cost IS NOT NULL THEN NULL
                        WHEN c.cost_source = {$customProductSource} THEN {$customProduct}
                        WHEN r.order_external_id IS NULL THEN {$noLinnworksOrder}
                        WHEN m.line_id IS NULL AND f.sku IS NULL THEN {$noMatchingLine}
                        ELSE {$noCost}
                    END,
                    CASE WHEN r.has_unclassified THEN {$unclassifiedRelatedOrder} END
                ], NULL)
            FROM catalog.product_profit_sale_lines l
            LEFT JOIN line_cost c ON c.line_id = l.shopwired_order_line_id
            LEFT JOIN related_order r ON r.order_external_id = l.order_external_id
            LEFT JOIN matched_line m ON m.line_id = l.shopwired_order_line_id
            LEFT JOIN fallback_sku f ON f.sku = l.sku
            WHERE l.placed_at >= placed_from AND l.placed_at < placed_before
                AND (c.unit_cost IS NULL OR r.has_unclassified)
            \$fn\$
            SQL);

        DB::statement('ALTER FUNCTION ' . self::FUNCTION . ' OWNER TO postgres');
        // intentional: the catalog default privileges grant authenticated EXECUTE; the report is admin-only, enforced by its route.
        DB::statement('REVOKE ALL ON FUNCTION ' . self::FUNCTION . ' FROM PUBLIC, anon, authenticated');
        DB::statement('GRANT EXECUTE ON FUNCTION ' . self::FUNCTION . ' TO service_role');

        DB::statement(<<<'SQL'
            COMMENT ON FUNCTION catalog.product_profit_exceptions_between(timestamptz, timestamptz) IS
            'One row per catalog.product_profit_sale_lines line placed in range that has no cost in '
            'catalog.order_line_costs_between or whose sale has an unclassified related Linnworks order. quantity and '
            'net_sales are as sold, before returns. reasons: one of custom_product (never costed), no_linnworks_order (no '
            'Linnworks order matches the sale), no_matching_line (no Linnworks line matches the SKU and no single stock '
            'item has it as item number) or no_cost (a line or stock item matches but has no despatch or default supplier '
            'cost) when the line has no cost, then unclassified_related_order when such an order was reached.'
            SQL);
    }

    public function down(): void
    {
        DB::statement('DROP FUNCTION ' . self::FUNCTION);
    }
};

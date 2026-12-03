<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * One row per product line of a surviving ShopWired order, as the base the product profit report aggregates.
 *
 * Rows - every line of a catalog.orders_view order whose lifecycle_status is neither cancelled nor refunded
 * (part_refunded stays in at full value), except the Adhoc Shipping Charge SKUs 100324 and 1005688 (delivery income)
 * and lines with no ShopWired product id (gift vouchers). Lines with no cost keep their row with null cost.
 *
 * Absorbed delivery estimate - the order's catalog.orders_view estimate split across the order's rows in this view
 * by line total, or by quantity when those totals sum to zero; excluded lines take no share.
 *
 * Unit cost, first non-null of: the link view's despatch_unit_cost; the default supplier cost of the link view's
 * stock item; and, only when the link view has no stock item, the default supplier cost of the one stock item whose
 * item_number is the line's SKU (none when several carry it). A stock item's default supplier cost is its is_default
 * supplier row with the lowest supplier_id, its purchase_price when above zero in GBP or no currency. Stock item ids
 * are compared lower-cased: the link view lower-cases them, the suppliers table keeps Linnworks' capitals. The custom
 * product 1005684 is never costed: its Linnworks and supplier costs are both arbitrary. ShopWired's own cost_price is
 * never a cost source.
 *
 * @see 2026_12_03_400000_create_catalog_shopwired_linnworks_order_lines_view
 */
return new class extends Migration {
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE VIEW catalog.order_line_profits AS
            WITH
            line AS (
                SELECT
                    op.id,
                    o.external_id AS order_external_id,
                    o.placed_at,
                    o.payment_type,
                    o.absorbed_delivery_estimate AS order_absorbed_delivery_estimate,
                    op.sku,
                    op.title,
                    op.quantity,
                    op.total,
                    sum(op.total) OVER (PARTITION BY o.external_id) AS order_total,
                    sum(op.quantity) OVER (PARTITION BY o.external_id) AS order_quantity
                FROM catalog.orders_view o
                JOIN shopwired.order_products_resolved op ON op.order_external_id = o.external_id
                WHERE o.lifecycle_status NOT IN ('cancelled', 'refunded')
                    AND op.sku NOT IN ('100324', '1005688')
                    AND op.external_id IS NOT NULL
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
                LEFT JOIN catalog.shopwired_linnworks_order_lines lk ON lk.shopwired_order_line_id = l.id
                LEFT JOIN default_supplier_cost linked ON linked.stock_item_id = lk.stock_item_id
                LEFT JOIN sku_stock_item ssi ON lk.stock_item_id IS NULL AND ssi.item_number = l.sku
                LEFT JOIN default_supplier_cost by_sku ON by_sku.stock_item_id = ssi.stock_item_id
            )
            SELECT
                id AS shopwired_order_line_id,
                order_external_id,
                placed_at,
                sku,
                title,
                quantity,
                total AS net_sales,
                coalesce(despatch_cost, supplier_cost) AS unit_cost,
                CASE
                    WHEN sku = '1005684' THEN 'custom_product'
                    WHEN despatch_cost IS NOT NULL THEN 'linnworks_despatch'
                    WHEN supplier_cost IS NOT NULL THEN 'default_supplier'
                END AS cost_source,
                CASE
                    WHEN order_total <> 0 THEN order_absorbed_delivery_estimate * total / order_total
                    ELSE order_absorbed_delivery_estimate * quantity / nullif(order_quantity, 0)
                END AS absorbed_delivery_estimate,
                payment_type
            FROM costed
            SQL);

        DB::statement(<<<'SQL'
            COMMENT ON VIEW catalog.order_line_profits IS
            'One row per line of a catalog.orders_view order that is neither cancelled nor refunded, excluding the '
            'Adhoc Shipping Charge SKUs 100324 and 1005688 and lines with no ShopWired product id. All money is net of '
            'VAT. unit_cost: the Linnworks despatch cost, else the default supplier cost of the linked stock item, else '
            '(no linked stock item) that of the one stock item whose item_number is the SKU; NULL for the custom product '
            '1005684. cost_source names it: linnworks_despatch, default_supplier, custom_product or NULL. '
            'absorbed_delivery_estimate: the order''s estimate split across its rows here by total, or by quantity when '
            'the totals sum to zero.'
            SQL);
    }

    public function down(): void
    {
        DB::statement('DROP VIEW IF EXISTS catalog.order_line_profits');
    }
};

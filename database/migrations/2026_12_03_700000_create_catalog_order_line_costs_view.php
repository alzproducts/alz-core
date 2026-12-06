<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE VIEW catalog.order_line_costs AS
            WITH
            line AS (
                SELECT id, sku
                FROM shopwired.order_products_resolved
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
                coalesce(despatch_cost, supplier_cost) AS unit_cost,
                CASE
                    WHEN sku = '1005684' THEN 'custom_product'
                    WHEN despatch_cost IS NOT NULL THEN 'linnworks_despatch'
                    WHEN supplier_cost IS NOT NULL THEN 'default_supplier'
                END AS cost_source
            FROM costed
            SQL);

        DB::statement(<<<'SQL'
            COMMENT ON VIEW catalog.order_line_costs IS
            'One row per shopwired.order_products_resolved line, with no order or line filters. unit_cost (net of VAT): '
            'the Linnworks despatch cost, else the default supplier cost of the linked stock item, else (no linked '
            'stock item) that of the one stock item whose item_number is the SKU; NULL for the custom product 1005684 '
            'and for lines with no cost. cost_source names it: linnworks_despatch, default_supplier, custom_product or '
            'NULL.'
            SQL);
    }

    public function down(): void
    {
        DB::statement('DROP VIEW IF EXISTS catalog.order_line_costs');
    }
};

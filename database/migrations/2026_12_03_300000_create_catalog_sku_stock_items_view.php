<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Resolves each distinct Linnworks item number to one stock item and its default supplier cost.
 */
return new class extends Migration {
    public function up(): void
    {
        // intentional: item_number is not unique and the sync keeps logically deleted items, so one winner per SKU is picked here, not by an index.
        // intentional: a deleted item is ranked last, not excluded — historic order lines may only match it.
        DB::statement(<<<'SQL'
            CREATE VIEW catalog.sku_stock_items AS
            WITH ranked_items AS (
                SELECT DISTINCT ON (si.item_number)
                    si.item_number,
                    si.stock_item_id
                FROM linnworks.stock_items si
                WHERE si.item_number ~ '\S'
                ORDER BY
                    si.item_number,
                    si.is_logically_deleted,
                    si.is_archived,
                    si.linnworks_created_at DESC NULLS LAST,
                    si.stock_item_id
            ),
            default_suppliers AS (
                SELECT DISTINCT ON (s.stock_item_id)
                    s.stock_item_id,
                    s.purchase_price,
                    s.supplier_currency
                FROM linnworks.stock_item_suppliers s
                WHERE s.is_default
                ORDER BY s.stock_item_id, s.supplier_id
            )
            SELECT
                r.item_number AS sku,
                r.stock_item_id,
                CASE
                    WHEN d.purchase_price > 0 AND COALESCE(NULLIF(btrim(d.supplier_currency), ''), 'GBP') = 'GBP'
                        THEN d.purchase_price
                END AS default_supplier_cost
            FROM ranked_items r
            LEFT JOIN default_suppliers d ON d.stock_item_id = r.stock_item_id
            SQL);

        DB::statement(<<<'SQL'
            COMMENT ON VIEW catalog.sku_stock_items IS
            'One row per distinct non-blank Linnworks item number: the stock item it resolves to (not logically deleted '
            'first, then not archived, then newest) and that item''s default supplier purchase price, VAT exclusive. default_supplier_cost '
            'is NULL when there is no default supplier, its price is not above zero, or its currency is set and not GBP. '
            'Resolves by item number only; no alias or channel SKU resolution.'
            SQL);
    }

    public function down(): void
    {
        DB::statement('DROP VIEW IF EXISTS catalog.sku_stock_items');
    }
};

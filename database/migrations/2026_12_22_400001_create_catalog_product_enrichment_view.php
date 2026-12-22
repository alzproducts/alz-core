<?php

declare(strict_types=1);

use App\Infrastructure\Mixpanel\LookupTables\ProductLookupTableProvider;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * One row per SKU, for the Mixpanel product lookup table: ShopWired products and variations with their Linnworks
 * category and default supplier, then the Linnworks stock items ShopWired does not sell.
 *
 * @see ProductLookupTableProvider
 */
return new class extends Migration {
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE VIEW catalog.product_enrichment_view AS
            SELECT DISTINCT ON (sku)
                sku,
                COALESCE(group_identifier, sku) AS group_identifier,
                title,
                default_category,
                default_supplier
            FROM (
                SELECT
                    p.sku AS sku,
                    p.external_id::text AS group_identifier,
                    p.title AS title,
                    si.category_name AS default_category,
                    s.supplier_name AS default_supplier
                FROM shopwired.products p
                LEFT JOIN linnworks.stock_items si ON si.item_number = p.sku
                LEFT JOIN linnworks.stock_item_suppliers s
                    ON s.stock_item_id = si.stock_item_id AND s.is_default = true
                WHERE p.sku IS NOT NULL AND p.sku != ''

                UNION ALL

                SELECT
                    pv.sku AS sku,
                    pv.product_external_id::text AS group_identifier,
                    p.title AS title,
                    si.category_name AS default_category,
                    s.supplier_name AS default_supplier
                FROM shopwired.product_variations pv
                JOIN shopwired.products p ON p.external_id = pv.product_external_id
                LEFT JOIN linnworks.stock_items si ON si.item_number = pv.sku
                LEFT JOIN linnworks.stock_item_suppliers s
                    ON s.stock_item_id = si.stock_item_id AND s.is_default = true
                WHERE pv.sku IS NOT NULL AND pv.sku != ''

                UNION ALL

                SELECT
                    si.item_number AS sku,
                    si.item_number AS group_identifier,
                    si.item_title AS title,
                    si.category_name AS default_category,
                    s.supplier_name AS default_supplier
                FROM linnworks.stock_items si
                LEFT JOIN linnworks.stock_item_suppliers s
                    ON s.stock_item_id = si.stock_item_id AND s.is_default = true
                WHERE si.item_number != ''
                AND NOT EXISTS (
                    SELECT 1 FROM shopwired.products p WHERE p.sku = si.item_number
                )
                AND NOT EXISTS (
                    SELECT 1 FROM shopwired.product_variations pv WHERE pv.sku = si.item_number
                )
            ) combined
            ORDER BY sku, default_supplier NULLS LAST
            SQL);

        // intentional: the catalog default privileges grant authenticated SELECT; only the Mixpanel sync reads this view.
        DB::statement('REVOKE ALL ON catalog.product_enrichment_view FROM authenticated, anon');
    }

    public function down(): void
    {
        DB::statement('DROP VIEW IF EXISTS catalog.product_enrichment_view');
    }
};

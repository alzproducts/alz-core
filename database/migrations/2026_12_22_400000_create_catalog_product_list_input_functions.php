<?php

declare(strict_types=1);

use App\Infrastructure\Catalog\Queries\ProductList\ProductListSql;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The parts of the product list input rows that hang off a page's SKUs and product ids: each SKU's Linnworks stock
 * item with its default supplier, and each product's variations as one JSON array.
 *
 * The product list fingerprint hashes the JSON text, so key order is part of the contract and every pick or aggregate
 * is ordered by a unique key.
 *
 * @see ProductListSql
 */
return new class extends Migration {
    private const string STOCK_ITEMS = 'catalog.product_list_stock_items(text[])';

    private const string VARIATIONS = 'catalog.product_list_variations(uuid[])';

    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE FUNCTION catalog.product_list_stock_items(skus text[])
            RETURNS TABLE (sku text, stock_item json)
            LANGUAGE sql
            STABLE
            SECURITY DEFINER
            SET search_path = ''
            AS $fn$
            WITH item AS MATERIALIZED (
                SELECT DISTINCT ON (i.item_number)
                    i.item_number, i.stock_item_id, i.barcode, i.minimum_level, i.weight, i.weight_unit, i.height,
                    i.width, i.depth, i.is_composite, i.category_name, i.quantity, i.available, i.in_order, i.due, i.jit
                FROM linnworks.stock_items i
                WHERE i.item_number = ANY (skus)
                ORDER BY i.item_number, i.id
            )
            SELECT
                si.item_number,
                json_build_object(
                    'barcode', si.barcode,
                    'minimum_level', si.minimum_level,
                    'weight', si.weight,
                    'weight_unit', si.weight_unit,
                    'height', si.height,
                    'width', si.width,
                    'depth', si.depth,
                    'is_composite', si.is_composite,
                    'category_name', si.category_name,
                    'quantity', si.quantity,
                    'available', si.available,
                    'in_order', si.in_order,
                    'due', si.due,
                    'jit', si.jit,
                    'default_supplier', sp.supplier
                )
            FROM item si
            LEFT JOIN (
                SELECT DISTINCT ON (ss.stock_item_id)
                    ss.stock_item_id,
                    json_build_object(
                        'supplier_name', ss.supplier_name,
                        'purchase_price', ss.purchase_price,
                        'is_default', ss.is_default,
                        'code', ss.code,
                        'supplier_barcode', ss.supplier_barcode,
                        'lead_time', ss.lead_time,
                        'supplier_min_order_qty', ss.supplier_min_order_qty,
                        'supplier_pack_size', ss.supplier_pack_size,
                        'min_price', ss.min_price,
                        'max_price', ss.max_price,
                        'average_price', ss.average_price,
                        'average_lead_time', ss.average_lead_time
                    ) AS supplier
                FROM linnworks.stock_item_suppliers ss
                WHERE ss.is_default AND ss.stock_item_id IN (SELECT item.stock_item_id FROM item)
                ORDER BY ss.stock_item_id, ss.id
            ) sp ON sp.stock_item_id = si.stock_item_id
            $fn$
            SQL);

        DB::statement(<<<'SQL'
            CREATE FUNCTION catalog.product_list_variations(product_ids uuid[])
            RETURNS TABLE (product_id uuid, variations json)
            LANGUAGE sql
            STABLE
            SECURITY DEFINER
            SET search_path = ''
            AS $fn$
            WITH variation AS MATERIALIZED (
                SELECT
                    pv.product_id, pv.external_id, pv.sku, pv.gtin, pv.price, pv.cost_price, pv.sale_price,
                    pv.effective_price, pv.is_on_sale, pv.profit_margin, pv.available_stock, pv.physical_stock,
                    pv.weight, pv.mpn, pv.image_index, pv.options, pv.created_at, pv.updated_at, pv.popularity_rank,
                    pv.popularity_max, pv.stock_value
                FROM catalog.product_variations_view pv
                WHERE pv.product_id = ANY (product_ids)
            )
            SELECT
                v.product_id,
                json_agg(
                    json_build_object(
                        'external_id', v.external_id,
                        'sku', v.sku,
                        'gtin', v.gtin,
                        'price', v.price,
                        'cost_price', v.cost_price,
                        'sale_price', v.sale_price,
                        'rrp', e.rrp,
                        'effective_price', v.effective_price,
                        'is_on_sale', v.is_on_sale,
                        'profit_margin', v.profit_margin,
                        'available_stock', v.available_stock,
                        'physical_stock', v.physical_stock,
                        'weight', v.weight,
                        'mpn', v.mpn,
                        'image_index', v.image_index,
                        'options', v.options,
                        'created_at', v.created_at,
                        'updated_at', v.updated_at,
                        'popularity_rank', v.popularity_rank,
                        'popularity_max', v.popularity_max,
                        'stock_value', v.stock_value,
                        'stock_item', s.stock_item
                    )
                    ORDER BY v.external_id
                )
            FROM variation v
            LEFT JOIN catalog.product_extra_data e ON e.sku = v.sku
            LEFT JOIN catalog.product_list_stock_items(
                ARRAY(SELECT variation.sku FROM variation WHERE variation.sku IS NOT NULL)
            ) s ON s.sku = v.sku
            GROUP BY v.product_id
            $fn$
            SQL);

        foreach ([self::STOCK_ITEMS, self::VARIATIONS] as $function) {
            DB::statement("ALTER FUNCTION {$function} OWNER TO postgres");
            DB::statement("REVOKE ALL ON FUNCTION {$function} FROM PUBLIC, anon, authenticated");
            DB::statement("GRANT EXECUTE ON FUNCTION {$function} TO service_role");
        }
    }

    public function down(): void
    {
        DB::statement('DROP FUNCTION IF EXISTS ' . self::VARIATIONS);
        DB::statement('DROP FUNCTION IF EXISTS ' . self::STOCK_ITEMS);
    }
};

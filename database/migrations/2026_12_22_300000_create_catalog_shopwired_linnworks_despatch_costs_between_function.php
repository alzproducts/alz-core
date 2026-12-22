<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Costs a pack whose loose Linnworks lines cover only some of its components, as when staff swap one for another item:
 * the covered components at their despatch cost, the others at their default supplier cost.
 *
 * catalog.shopwired_linnworks_despatch_costs_between takes over the costing and returns that mixed cost in its own
 * column, so catalog.shopwired_linnworks_order_lines still holds despatch costs alone and
 * catalog.order_line_costs_between can name the source of each cost.
 *
 * @see 2026_12_21_100001_update_catalog_shopwired_linnworks_order_lines_between_functions
 */
return new class extends Migration {
    /** Linnworks relation type joining a merged order (parent) to each order merged into it (child). */
    private const string MERGE_RELATION_TYPE = "'ORDER MERGE'";

    /** The only currency a default supplier price is used in; a blank supplier currency means it too. */
    private const string SUPPLIER_COST_CURRENCY = "'GBP'";

    /** The made-to-order product, sold at any price and never costed. */
    private const string CUSTOM_PRODUCT_SKU = "'1005684'";

    private const string SOURCE_CUSTOM_PRODUCT = "'custom_product'";

    private const string SOURCE_DESPATCH = "'linnworks_despatch'";

    private const string SOURCE_DESPATCH_AND_SUPPLIER = "'linnworks_despatch_and_default_supplier'";

    private const string SOURCE_SUPPLIER = "'default_supplier'";

    private const int TWELVE_MONTH_ROWS = 50_000;

    private const string DESPATCH_COSTS = 'catalog.shopwired_linnworks_despatch_costs_between(timestamptz, timestamptz)';

    public function up(): void
    {
        $this->createDespatchCosts();
        $this->replaceOrderLines(<<<'SQL'
            SELECT c.shopwired_order_line_id, c.despatch_unit_cost, c.stock_item_id
            FROM catalog.shopwired_linnworks_despatch_costs_between(placed_from, placed_before) c
            SQL);
        $this->replaceLineCosts(
            'catalog.shopwired_linnworks_despatch_costs_between',
            'lk.part_supplier_unit_cost',
            'WHEN part_supplier_cost IS NOT NULL THEN ' . self::SOURCE_DESPATCH_AND_SUPPLIER,
        );

        DB::statement(<<<'SQL'
            COMMENT ON VIEW catalog.order_line_costs IS
            'One row per shopwired.order_products_resolved line, with no order or line filters. unit_cost (net of VAT): '
            'the Linnworks despatch cost, else for a pack sent with only some of its components those at their despatch '
            'cost plus the others at their default supplier cost, else the default supplier cost of the linked stock '
            'item, else (no linked stock item) that of the one stock item whose item_number is the SKU; NULL for the '
            'custom product 1005684 and for lines with no cost. cost_source names it: linnworks_despatch, '
            'linnworks_despatch_and_default_supplier, default_supplier, custom_product or NULL. Wraps '
            'catalog.order_line_costs_between.'
            SQL);
    }

    public function down(): void
    {
        $this->replaceLineCosts('catalog.shopwired_linnworks_order_lines_between', 'NULL::numeric', '');
        $this->replaceOrderLines(<<<SQL
            WITH
            {$this->componentCtes()}
            pack_cost AS (
                SELECT n.line_id, sum(d.unit_cost * n.units_per_pack) AS unit_cost
                FROM pack_need n
                LEFT JOIN despatched d ON d.order_external_id = n.order_external_id AND d.component_id = n.component_id
                LEFT JOIN sold_separately s ON s.order_external_id = n.order_external_id AND s.component_id = n.component_id
                LEFT JOIN other_sale os ON os.order_external_id = n.order_external_id AND os.component_id = n.component_id
                GROUP BY n.line_id
                HAVING bool_and(
                    coalesce(d.costed_units, 0) - coalesce(s.units, 0) - coalesce(os.units, 0) >= n.units_claimed
                )
            )
            SELECT m.line_id, coalesce(m.unit_cost, p.unit_cost), m.stock_item_id
            FROM matched_line m
            LEFT JOIN pack_cost p ON p.line_id = m.line_id
            SQL);
        DB::statement('DROP FUNCTION ' . self::DESPATCH_COSTS);

        DB::statement(<<<'SQL'
            COMMENT ON VIEW catalog.order_line_costs IS
            'One row per shopwired.order_products_resolved line, with no order or line filters. unit_cost (net of VAT): '
            'the Linnworks despatch cost, else the default supplier cost of the linked stock item, else (no linked '
            'stock item) that of the one stock item whose item_number is the SKU; NULL for the custom product 1005684 '
            'and for lines with no cost. cost_source names it: linnworks_despatch, default_supplier, custom_product or '
            'NULL. Wraps catalog.order_line_costs_between.'
            SQL);
    }

    private function createDespatchCosts(): void
    {
        $rows = self::TWELVE_MONTH_ROWS;

        DB::statement(<<<SQL
            CREATE FUNCTION catalog.shopwired_linnworks_despatch_costs_between(placed_from timestamptz, placed_before timestamptz)
            RETURNS TABLE (
                shopwired_order_line_id uuid,
                despatch_unit_cost numeric,
                part_supplier_unit_cost numeric,
                stock_item_id text
            )
            LANGUAGE sql
            STABLE
            SECURITY DEFINER
            ROWS {$rows}
            SET search_path = ''
            AS \$fn\$
            WITH
            {$this->componentCtes()}
            {$this->defaultSupplierCostCte()},
            component_cost AS (
                SELECT
                    n.line_id,
                    n.units_per_pack,
                    d.unit_cost AS despatch_cost,
                    sc.unit_cost AS supplier_cost,
                    coalesce(d.costed_units, 0) - coalesce(s.units, 0) - coalesce(os.units, 0) >= n.units_claimed AS is_covered
                FROM pack_need n
                LEFT JOIN despatched d ON d.order_external_id = n.order_external_id AND d.component_id = n.component_id
                LEFT JOIN sold_separately s ON s.order_external_id = n.order_external_id AND s.component_id = n.component_id
                LEFT JOIN other_sale os ON os.order_external_id = n.order_external_id AND os.component_id = n.component_id
                LEFT JOIN default_supplier_cost sc ON sc.stock_item_id = n.component_id
            ),
            pack_cost AS (
                SELECT
                    c.line_id,
                    bool_and(c.is_covered) AS is_all_despatched,
                    sum(CASE WHEN c.is_covered THEN c.despatch_cost ELSE c.supplier_cost END * c.units_per_pack) AS unit_cost
                FROM component_cost c
                GROUP BY c.line_id
                HAVING bool_or(c.is_covered) AND bool_and(c.is_covered OR c.supplier_cost IS NOT NULL)
            )
            SELECT
                m.line_id,
                coalesce(m.unit_cost, CASE WHEN p.is_all_despatched THEN p.unit_cost END),
                CASE WHEN NOT p.is_all_despatched THEN p.unit_cost END,
                m.stock_item_id
            FROM matched_line m
            LEFT JOIN pack_cost p ON p.line_id = m.line_id
            \$fn\$
            SQL);
        DB::statement('ALTER FUNCTION ' . self::DESPATCH_COSTS . ' OWNER TO postgres');
        DB::statement('REVOKE ALL ON FUNCTION ' . self::DESPATCH_COSTS . ' FROM PUBLIC, anon, authenticated');
        DB::statement('GRANT EXECUTE ON FUNCTION ' . self::DESPATCH_COSTS . ' TO service_role');

        DB::statement(<<<'SQL'
            COMMENT ON FUNCTION catalog.shopwired_linnworks_despatch_costs_between(timestamptz, timestamptz) IS
            'One row per line of a surviving ShopWired order placed in range. despatch_unit_cost and stock_item_id: as '
            'catalog.shopwired_linnworks_order_lines describes. part_supplier_unit_cost: only when despatch_unit_cost is '
            'NULL and the Linnworks orders cover at least one but not every component of the pack, the sum of each '
            'covered component''s despatch unit cost and each other component''s default supplier cost times its units '
            'per pack; NULL when one of those others has no default supplier cost.'
            SQL);
    }

    private function replaceOrderLines(string $body): void
    {
        $rows = self::TWELVE_MONTH_ROWS;

        DB::statement(<<<SQL
            CREATE OR REPLACE FUNCTION catalog.shopwired_linnworks_order_lines_between(placed_from timestamptz, placed_before timestamptz)
            RETURNS TABLE (
                shopwired_order_line_id uuid,
                despatch_unit_cost numeric,
                stock_item_id text
            )
            LANGUAGE sql
            STABLE
            SECURITY DEFINER
            ROWS {$rows}
            SET search_path = ''
            AS \$fn\$
            {$body}
            \$fn\$
            SQL);
    }

    private function replaceLineCosts(string $despatchCosts, string $partSupplierCost, string $partSupplierSource): void
    {
        $customProductSku = self::CUSTOM_PRODUCT_SKU;
        $customProduct = self::SOURCE_CUSTOM_PRODUCT;
        $despatch = self::SOURCE_DESPATCH;
        $supplier = self::SOURCE_SUPPLIER;
        $rows = self::TWELVE_MONTH_ROWS;

        DB::statement(<<<SQL
            CREATE OR REPLACE FUNCTION catalog.order_line_costs_between(placed_from timestamptz, placed_before timestamptz)
            RETURNS TABLE (
                shopwired_order_line_id uuid,
                unit_cost numeric,
                cost_source text
            )
            LANGUAGE sql
            STABLE
            SECURITY DEFINER
            ROWS {$rows}
            SET search_path = ''
            AS \$fn\$
            WITH
            line AS (
                SELECT op.id, op.sku
                FROM shopwired.orders o
                JOIN shopwired.order_products_resolved op ON op.order_id = o.id
                WHERE o.order_placed_at >= placed_from AND o.order_placed_at < placed_before
            ),
            {$this->defaultSupplierCostCte()},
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
                    CASE WHEN l.sku <> {$customProductSku} THEN lk.despatch_unit_cost END AS despatch_cost,
                    CASE WHEN l.sku <> {$customProductSku} THEN {$partSupplierCost} END AS part_supplier_cost,
                    CASE WHEN l.sku <> {$customProductSku} THEN coalesce(linked.unit_cost, by_sku.unit_cost) END AS supplier_cost
                FROM line l
                LEFT JOIN {$despatchCosts}(placed_from, placed_before) lk
                    ON lk.shopwired_order_line_id = l.id
                LEFT JOIN default_supplier_cost linked ON linked.stock_item_id = lk.stock_item_id
                LEFT JOIN sku_stock_item ssi ON lk.stock_item_id IS NULL AND ssi.item_number = l.sku
                LEFT JOIN default_supplier_cost by_sku ON by_sku.stock_item_id = ssi.stock_item_id
            )
            SELECT
                id AS shopwired_order_line_id,
                coalesce(despatch_cost, part_supplier_cost, supplier_cost) AS unit_cost,
                CASE
                    WHEN sku = {$customProductSku} THEN {$customProduct}
                    WHEN despatch_cost IS NOT NULL THEN {$despatch}
                    {$partSupplierSource}
                    WHEN supplier_cost IS NOT NULL THEN {$supplier}
                END AS cost_source
            FROM costed
            \$fn\$
            SQL);
    }

    private function defaultSupplierCostCte(): string
    {
        $currency = self::SUPPLIER_COST_CURRENCY;

        return <<<SQL
            default_supplier_cost AS (
                SELECT DISTINCT ON (lower(stock_item_id))
                    lower(stock_item_id) AS stock_item_id,
                    CASE
                        WHEN purchase_price > 0 AND coalesce(nullif(supplier_currency, ''), {$currency}) = {$currency}
                            THEN purchase_price
                    END AS unit_cost
                FROM linnworks.stock_item_suppliers
                WHERE is_default
                ORDER BY lower(stock_item_id), supplier_id, updated_at DESC, id
            )
            SQL;
    }

    /** What each pack line needs, and what its Linnworks orders despatched, sold separately and brought from other sales. */
    private function componentCtes(): string
    {
        $mergeRelation = self::MERGE_RELATION_TYPE;

        return <<<SQL
            line_item AS MATERIALIZED (
                SELECT
                    i.shopwired_order_line_id AS line_id,
                    i.stock_item_id,
                    i.quantity,
                    i.despatch_unit_cost,
                    i.fulfilling_linnworks_order_ids AS fulfilling_ids,
                    i.merged_away_linnworks_order_ids AS merged_away_ids
                FROM catalog.shopwired_linnworks_order_line_items_between(placed_from, placed_before) i
            ),
            matched_line AS MATERIALIZED (
                SELECT
                    i.line_id,
                    sum(i.despatch_unit_cost * i.quantity) FILTER (WHERE i.despatch_unit_cost IS NOT NULL AND i.quantity > 0)
                        / NULLIF(sum(i.quantity) FILTER (WHERE i.despatch_unit_cost IS NOT NULL AND i.quantity > 0), 0) AS unit_cost,
                    CASE WHEN count(DISTINCT i.stock_item_id) = 1 THEN min(i.stock_item_id) END AS stock_item_id
                FROM line_item i
                GROUP BY i.line_id
            ),
            pack_component AS (
                SELECT
                    d.pack_stock_item_id::text AS pack_id,
                    d.component_stock_item_id::text AS component_id,
                    d.quantity AS units_per_pack
                FROM linnworks.composite_definitions d
                WHERE d.quantity > 0
            ),
            pack_sku AS (
                SELECT si.item_number AS sku, min(lower(si.stock_item_id)) AS pack_id
                FROM linnworks.stock_items si
                WHERE si.item_number <> ''
                    AND lower(si.stock_item_id) IN (SELECT pc.pack_id FROM pack_component pc)
                GROUP BY si.item_number
                HAVING count(DISTINCT lower(si.stock_item_id)) = 1
            ),
            pack_need AS MATERIALIZED (
                SELECT
                    m.line_id,
                    op.order_external_id,
                    pc.component_id,
                    pc.units_per_pack,
                    sum(op.quantity * pc.units_per_pack) OVER (
                        PARTITION BY op.order_external_id, pc.component_id ORDER BY op.sku, op.quantity, m.line_id
                        ROWS BETWEEN UNBOUNDED PRECEDING AND CURRENT ROW
                    ) AS units_claimed
                FROM matched_line m
                JOIN shopwired.order_products_resolved op ON op.id = m.line_id
                LEFT JOIN (SELECT DISTINCT c.pack_id FROM pack_component c) matched_pack ON matched_pack.pack_id = m.stock_item_id
                LEFT JOIN pack_sku ps ON ps.sku = op.sku
                JOIN pack_component pc ON pc.pack_id = coalesce(matched_pack.pack_id, ps.pack_id)
                WHERE m.unit_cost IS NULL AND op.quantity > 0
            ),
            pack_order AS (
                SELECT DISTINCT n.order_external_id, i.fulfilling_ids, i.merged_away_ids
                FROM pack_need n
                JOIN line_item i ON i.line_id = n.line_id
            ),
            despatched AS (
                SELECT
                    po.order_external_id,
                    lower(c.stock_item_id::text) AS component_id,
                    sum(c.quantity) AS costed_units,
                    sum(c.despatch_unit_cost * c.quantity) / sum(c.quantity) AS unit_cost
                FROM pack_order po
                CROSS JOIN LATERAL unnest(po.fulfilling_ids) AS fulfilling (linnworks_order_id)
                JOIN linnworks.order_item_costs c ON c.linnworks_order_id = fulfilling.linnworks_order_id
                WHERE c.despatch_unit_cost IS NOT NULL AND c.quantity > 0
                GROUP BY po.order_external_id, lower(c.stock_item_id::text)
            ),
            sold_separately AS (
                SELECT op.order_external_id, s.stock_item_id AS component_id, sum(op.quantity) AS units
                FROM (
                    SELECT DISTINCT i.line_id, i.stock_item_id FROM line_item i WHERE i.stock_item_id IS NOT NULL
                ) s
                JOIN shopwired.order_products_resolved op ON op.id = s.line_id
                WHERE op.order_external_id IN (SELECT n.order_external_id FROM pack_need n)
                    AND op.id NOT IN (SELECT n.line_id FROM pack_need n)
                GROUP BY op.order_external_id, s.stock_item_id
            ),
            merged_from_other_sale AS (
                SELECT DISTINCT po.order_external_id, mr.child_linnworks_order_id AS linnworks_order_id
                FROM pack_order po
                CROSS JOIN LATERAL unnest(po.fulfilling_ids || po.merged_away_ids) AS own (linnworks_order_id)
                JOIN linnworks.order_relations mr
                    ON mr.parent_linnworks_order_id = own.linnworks_order_id
                    AND mr.link_type = {$mergeRelation}
                WHERE mr.child_linnworks_order_id <> ALL (po.fulfilling_ids || po.merged_away_ids)
            ),
            other_sale AS (
                SELECT f.order_external_id, lower(c.stock_item_id::text) AS component_id, sum(c.quantity) AS units
                FROM merged_from_other_sale f
                JOIN linnworks.order_item_costs c ON c.linnworks_order_id = f.linnworks_order_id
                WHERE c.quantity > 0
                GROUP BY f.order_external_id, lower(c.stock_item_id::text)
            ),
            SQL;
    }
};

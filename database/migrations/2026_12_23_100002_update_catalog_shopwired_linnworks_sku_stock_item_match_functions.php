<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Finds the stock item of a line sold under an old or channel SKU through catalog.sku_stock_items, once the exact SKU
 * match has failed: for its Linnworks order lines, its pack's components and its default supplier cost.
 *
 * intentional: `SET jit = off` and the MATERIALIZED pack_sku — Postgres costs catalog.sku_aliases' recursion far too
 * high and its rows too low, so without them a year's costs spend about a second compiling or rescan the view per line.
 *
 * @see 2026_12_22_200000_update_catalog_shopwired_linnworks_order_line_items_between_function
 * @see 2026_12_22_300000_create_catalog_shopwired_linnworks_despatch_costs_between_function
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

    private const string FULFILLING_LINK_TYPES = "'direct', 'split', 'merged'";

    private const string MERGED_AWAY_LINK_TYPE = "'merge_source'";

    private const string SUPERSEDED_ORDER_STATUSES = "'cancelled', 'refunded'";

    public function up(): void
    {
        $this->replaceLineItems($this->lineItemsBody(
            'ssi.stock_item_id',
            'LEFT JOIN catalog.sku_stock_items ssi ON ssi.sku = op.sku',
            <<<'SQL'
                SELECT t.*
                FROM (
                    SELECT p.*, bool_or(p.is_sku_match) OVER (PARTITION BY p.shopwired_order_line_id) AS has_sku_match
                    FROM possible_match p
                    WHERE p.is_sku_match OR p.stock_item_id = p.sku_stock_item_id
                ) t
                WHERE t.is_sku_match OR NOT t.has_sku_match
                SQL,
        ));
        $this->replaceDespatchCosts(<<<'SQL'
            SELECT n.sku, n.pack_id FROM numbered_pack n
            UNION ALL
            SELECT ssi.sku, ssi.stock_item_id
            FROM catalog.sku_stock_items ssi
            WHERE ssi.stock_item_id IN (SELECT pc.pack_id FROM pack_component pc)
                AND ssi.sku NOT IN (SELECT n.sku FROM numbered_pack n)
            SQL);
        $this->replaceLineCosts('', 'catalog.sku_stock_items');

        DB::statement(<<<'SQL'
            COMMENT ON FUNCTION catalog.shopwired_linnworks_order_line_items_between(timestamptz, timestamptz) IS
            'One row per line of a surviving ShopWired order placed in range and each Linnworks line it matches: a '
            'line of its direct, split or merged related orders whose sku, channel_sku or item_number equals its SKU, '
            'or whose own stock item''s item_number does; when none does, one whose stock item is the SKU''s in '
            'catalog.sku_stock_items. A line with no match has one row with NULL Linnworks line '
            'columns. fulfilling_linnworks_order_ids: the ShopWired order''s direct, split and merged related orders; '
            'merged_away_linnworks_order_ids: its merge_source ones; each NULL when there is none.'
            SQL);

        DB::statement(<<<'SQL'
            COMMENT ON VIEW catalog.shopwired_linnworks_order_lines IS
            'One row per line of a surviving ShopWired order. A line matches the Linnworks lines of its direct, split '
            'and merged related orders whose sku, channel_sku or item_number equals its SKU, or whose own stock item''s '
            'item_number does; when none does, those whose stock item is the SKU''s in catalog.sku_stock_items. '
            'despatch_unit_cost: quantity-weighted average of the matched lines'' non-null despatch '
            'unit cost over quantities above zero; when none and the line is a pack in linnworks.composite_definitions, '
            'the sum of each component''s despatch unit cost times its units per pack as now defined, only when '
            'those Linnworks orders hold enough costed top-level units of every component beyond the ones sold as '
            'separate lines or merged in from other sales; otherwise NULL. stock_item_id: the matched stock item, '
            'lower-cased, only when exactly one matched, otherwise NULL. Wraps '
            'catalog.shopwired_linnworks_order_lines_between.'
            SQL);

        DB::statement(<<<'SQL'
            COMMENT ON VIEW catalog.order_line_costs IS
            'One row per shopwired.order_products_resolved line, with no order or line filters. unit_cost (net of VAT): '
            'the Linnworks despatch cost, else for a pack sent with only some of its components those at their despatch '
            'cost plus the others at their default supplier cost, else the default supplier cost of the linked stock '
            'item, else (no linked stock item) that of the SKU''s stock item in catalog.sku_stock_items; NULL for the '
            'custom product 1005684 and for lines with no cost. cost_source names it: linnworks_despatch, '
            'linnworks_despatch_and_default_supplier, default_supplier, custom_product or NULL. Wraps '
            'catalog.order_line_costs_between.'
            SQL);
    }

    public function down(): void
    {
        $this->replaceLineCosts(<<<'SQL'
            sku_stock_item AS (
                SELECT item_number AS sku, min(lower(stock_item_id)) AS stock_item_id
                FROM linnworks.stock_items
                WHERE item_number <> ''
                GROUP BY item_number
                HAVING count(DISTINCT lower(stock_item_id)) = 1
            ),
            SQL, 'sku_stock_item');
        $this->replaceDespatchCosts('SELECT n.sku, n.pack_id FROM numbered_pack n');
        $this->replaceLineItems($this->lineItemsBody('NULL::text', '', 'SELECT p.* FROM possible_match p WHERE p.is_sku_match'));

        DB::statement(<<<'SQL'
            COMMENT ON FUNCTION catalog.shopwired_linnworks_order_line_items_between(timestamptz, timestamptz) IS
            'One row per line of a surviving ShopWired order placed in range and each Linnworks line it matches: a '
            'line of its direct, split or merged related orders whose sku, channel_sku or item_number equals its SKU, '
            'or whose own stock item''s item_number does. A line with no match has one row with NULL Linnworks line '
            'columns. fulfilling_linnworks_order_ids: the ShopWired order''s direct, split and merged related orders; '
            'merged_away_linnworks_order_ids: its merge_source ones; each NULL when there is none.'
            SQL);

        DB::statement(<<<'SQL'
            COMMENT ON VIEW catalog.shopwired_linnworks_order_lines IS
            'One row per line of a surviving ShopWired order. A line matches the Linnworks lines of its direct, split '
            'and merged related orders whose sku, channel_sku or item_number equals its SKU, or whose own stock item''s '
            'item_number does. despatch_unit_cost: quantity-weighted average of the matched lines'' non-null despatch '
            'unit cost over quantities above zero; when none and the line is a pack in linnworks.composite_definitions, '
            'the sum of each component''s despatch unit cost times its units per pack as now defined, only when '
            'those Linnworks orders hold enough costed top-level units of every component beyond the ones sold as '
            'separate lines or merged in from other sales; otherwise NULL. stock_item_id: the matched stock item, '
            'lower-cased, only when exactly one matched, otherwise NULL. Wraps '
            'catalog.shopwired_linnworks_order_lines_between.'
            SQL);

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

    private function replaceLineItems(string $body): void
    {
        $rows = self::TWELVE_MONTH_ROWS;

        // intentional: PL/pgSQL — Postgres 17 plans a SQL function's body without its dates and ignores plan_cache_mode there.
        // intentional: use_column — the returned column names are also PL/pgSQL variables, and the body means the columns.
        DB::statement(<<<SQL
            CREATE OR REPLACE FUNCTION catalog.shopwired_linnworks_order_line_items_between(placed_from timestamptz, placed_before timestamptz)
            RETURNS TABLE (
                shopwired_order_line_id uuid,
                linnworks_order_item_row_id uuid,
                stock_item_id text,
                quantity integer,
                despatch_unit_cost numeric,
                fulfilling_linnworks_order_ids uuid[],
                merged_away_linnworks_order_ids uuid[]
            )
            LANGUAGE plpgsql
            STABLE
            SECURITY DEFINER
            ROWS {$rows}
            SET search_path = ''
            SET plan_cache_mode = force_custom_plan
            SET jit = off
            AS \$fn\$
            #variable_conflict use_column
            BEGIN
                RETURN QUERY
                {$body};
            END
            \$fn\$
            SQL);
    }

    private function lineItemsBody(string $skuStockItem, string $skuStockItemJoin, string $matched): string
    {
        $fulfilling = self::FULFILLING_LINK_TYPES;
        $mergedAway = self::MERGED_AWAY_LINK_TYPE;
        $superseded = self::SUPERSEDED_ORDER_STATUSES;

        return <<<SQL
            WITH
            range_references AS (
                SELECT DISTINCT o.reference
                FROM shopwired.orders o
                WHERE o.order_placed_at >= placed_from AND o.order_placed_at < placed_before
            ),
            sales AS (
                SELECT s.external_id
                FROM (
                    SELECT DISTINCT ON (o.reference) o.external_id, o.reference, o.order_placed_at
                    FROM shopwired.orders o
                    JOIN range_references rr ON rr.reference = o.reference
                    ORDER BY o.reference,
                             CASE WHEN o.lifecycle_status IN ({$superseded}) THEN 1 ELSE 0 END,
                             o.external_id DESC
                ) s
                WHERE s.order_placed_at >= placed_from AND s.order_placed_at < placed_before
            ),
            line AS (
                SELECT op.id, op.order_external_id, op.sku, {$skuStockItem} AS sku_stock_item_id
                FROM sales s
                JOIN shopwired.order_products_resolved op ON op.order_external_id = s.external_id
                {$skuStockItemJoin}
            ),
            stock_item AS (
                SELECT lower(stock_item_id) AS stock_item_id, array_agg(item_number) AS item_numbers
                FROM linnworks.stock_items
                GROUP BY lower(stock_item_id)
            ),
            related_order AS MATERIALIZED (
                SELECT r.shopwired_order_external_id AS order_external_id, r.linnworks_order_id, r.link_type
                FROM catalog.shopwired_linnworks_related_orders_between(placed_from, placed_before) r
                WHERE r.link_type IN ({$fulfilling}, {$mergedAway})
            ),
            order_link AS (
                SELECT
                    r.order_external_id,
                    array_agg(r.linnworks_order_id) FILTER (WHERE r.link_type IN ({$fulfilling})) AS fulfilling_ids,
                    array_agg(r.linnworks_order_id) FILTER (WHERE r.link_type IN ({$mergedAway})) AS merged_away_ids
                FROM related_order r
                GROUP BY r.order_external_id
            ),
            possible_match AS (
                SELECT
                    l.id AS shopwired_order_line_id,
                    l.sku_stock_item_id,
                    c.row_id,
                    lower(c.stock_item_id::text) AS stock_item_id,
                    c.quantity,
                    c.despatch_unit_cost,
                    coalesce(l.sku IN (c.sku, c.channel_sku, c.item_number) OR l.sku = ANY (si.item_numbers), false) AS is_sku_match
                FROM line l
                JOIN related_order r ON r.order_external_id = l.order_external_id AND r.link_type IN ({$fulfilling})
                JOIN linnworks.order_item_costs c ON c.linnworks_order_id = r.linnworks_order_id
                LEFT JOIN stock_item si ON si.stock_item_id = lower(c.stock_item_id::text)
                WHERE l.sku <> ''
            ),
            matched AS (
                {$matched}
            )
            SELECT l.id, m.row_id, m.stock_item_id, m.quantity, m.despatch_unit_cost, ol.fulfilling_ids, ol.merged_away_ids
            FROM line l
            LEFT JOIN matched m ON m.shopwired_order_line_id = l.id
            LEFT JOIN order_link ol ON ol.order_external_id = l.order_external_id
            SQL;
    }

    private function replaceDespatchCosts(string $packSku): void
    {
        $rows = self::TWELVE_MONTH_ROWS;

        DB::statement(<<<SQL
            CREATE OR REPLACE FUNCTION catalog.shopwired_linnworks_despatch_costs_between(placed_from timestamptz, placed_before timestamptz)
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
            SET jit = off
            AS \$fn\$
            WITH
            {$this->componentCtes($packSku)}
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
    }

    private function replaceLineCosts(string $skuItemCte, string $skuItems): void
    {
        $customProductSku = self::CUSTOM_PRODUCT_SKU;
        $customProduct = self::SOURCE_CUSTOM_PRODUCT;
        $despatch = self::SOURCE_DESPATCH;
        $despatchAndSupplier = self::SOURCE_DESPATCH_AND_SUPPLIER;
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
            SET jit = off
            AS \$fn\$
            WITH
            line AS (
                SELECT op.id, op.sku
                FROM shopwired.orders o
                JOIN shopwired.order_products_resolved op ON op.order_id = o.id
                WHERE o.order_placed_at >= placed_from AND o.order_placed_at < placed_before
            ),
            {$this->defaultSupplierCostCte()},
            {$skuItemCte}
            costed AS (
                SELECT
                    l.*,
                    CASE WHEN l.sku <> {$customProductSku} THEN lk.despatch_unit_cost END AS despatch_cost,
                    CASE WHEN l.sku <> {$customProductSku} THEN lk.part_supplier_unit_cost END AS part_supplier_cost,
                    CASE WHEN l.sku <> {$customProductSku} THEN coalesce(linked.unit_cost, by_sku.unit_cost) END AS supplier_cost
                FROM line l
                LEFT JOIN catalog.shopwired_linnworks_despatch_costs_between(placed_from, placed_before) lk
                    ON lk.shopwired_order_line_id = l.id
                LEFT JOIN default_supplier_cost linked ON linked.stock_item_id = lk.stock_item_id
                LEFT JOIN {$skuItems} ssi ON lk.stock_item_id IS NULL AND ssi.sku = l.sku
                LEFT JOIN default_supplier_cost by_sku ON by_sku.stock_item_id = ssi.stock_item_id
            )
            SELECT
                id AS shopwired_order_line_id,
                coalesce(despatch_cost, part_supplier_cost, supplier_cost) AS unit_cost,
                CASE
                    WHEN sku = {$customProductSku} THEN {$customProduct}
                    WHEN despatch_cost IS NOT NULL THEN {$despatch}
                    WHEN part_supplier_cost IS NOT NULL THEN {$despatchAndSupplier}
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
    private function componentCtes(string $packSku): string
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
            numbered_pack AS (
                SELECT si.item_number AS sku, min(lower(si.stock_item_id)) AS pack_id
                FROM linnworks.stock_items si
                WHERE si.item_number <> ''
                    AND lower(si.stock_item_id) IN (SELECT pc.pack_id FROM pack_component pc)
                GROUP BY si.item_number
                HAVING count(DISTINCT lower(si.stock_item_id)) = 1
            ),
            pack_sku AS MATERIALIZED (
                {$packSku}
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

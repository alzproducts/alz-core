<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Adds the product profit report per ShopWired product beside the one per SKU. Both group the same entries (sale lines
 * and ad spend, already filtered) and share one statement for their figures, totals and paging, so only the grouping
 * differs. The SKU report's rows gain their ShopWired product id.
 *
 * @see 2026_12_22_210000_create_catalog_product_profit_report_functions
 */
return new class extends Migration {
    private const string PREVIOUS_FUNCTIONS = '2026_12_22_210000_create_catalog_product_profit_report_functions.php';

    /** Each sort of the SKU report and the row value it sorts by; text sorts by its own expression. */
    private const array SKU_REPORT_SORTS = [
        'profit' => 'r.profit',
        'net_sales' => 'r.net_sales',
        'units' => 'r.units',
        'margin_pct' => 'r.margin_pct',
        'sku' => null,
    ];

    private const array PRODUCT_REPORT_SORTS = [
        'profit' => 'r.profit',
        'net_sales' => 'r.net_sales',
        'units' => 'r.units',
        'margin_pct' => 'r.margin_pct',
        'sku_count' => 'r.sku_count',
    ];

    private const string ASCENDING = "'asc'";

    private const string DESCENDING = "'desc'";

    private const int TWELVE_MONTH_LINES = 50_000;

    private const string LINES = 'catalog.product_profit_lines_between(timestamptz, timestamptz)';

    private const string AD_SPEND = 'catalog.product_ad_spend_between(date, date, text[], bigint[])';

    private const string ENTRIES = 'catalog.product_profit_entries_between(timestamptz, timestamptz, date, date, text, boolean, text[], text[], bigint[])';

    private const string REPORT_ARGUMENTS = '(timestamptz, timestamptz, date, date, text, boolean, text[], text[], bigint[], text, text, bigint, bigint)';

    private const string SKU_REPORT = 'catalog.product_profit_report' . self::REPORT_ARGUMENTS;

    private const string PRODUCT_REPORT = 'catalog.product_profit_report_by_product' . self::REPORT_ARGUMENTS;

    public function up(): void
    {
        DB::statement('DROP FUNCTION ' . self::SKU_REPORT);

        $this->createEntries();
        $this->createSkuReport();
        $this->createProductReport();

        foreach ([self::ENTRIES, self::SKU_REPORT, self::PRODUCT_REPORT] as $function) {
            DB::statement("ALTER FUNCTION {$function} OWNER TO postgres");
            // intentional: the catalog default privileges grant authenticated EXECUTE; the report is staff-only, enforced by its route.
            DB::statement("REVOKE ALL ON FUNCTION {$function} FROM PUBLIC, anon, authenticated");
            DB::statement("GRANT EXECUTE ON FUNCTION {$function} TO service_role");
        }
    }

    public function down(): void
    {
        foreach ([self::PRODUCT_REPORT, self::SKU_REPORT, self::ENTRIES, self::LINES, self::AD_SPEND] as $function) {
            DB::statement("DROP FUNCTION {$function}");
        }

        (require __DIR__ . '/' . self::PREVIOUS_FUNCTIONS)->up();
    }

    private function createEntries(): void
    {
        $rows = self::TWELVE_MONTH_LINES;

        DB::statement(<<<SQL
            CREATE FUNCTION catalog.product_profit_entries_between(
                placed_from timestamptz,
                placed_before timestamptz,
                spend_from date,
                spend_to date,
                only_payment_type text,
                include_absorbed_delivery_estimate boolean,
                only_skus text[],
                ad_platforms text[],
                ad_campaign_ids bigint[]
            )
            RETURNS TABLE (
                shopwired_order_line_id uuid,
                order_external_id integer,
                placed_at timestamptz,
                sku text,
                shopwired_product_id integer,
                title text,
                units integer,
                net_sales numeric,
                cost numeric,
                absorbed_delivery_estimate numeric,
                refunds numeric,
                ad_spend numeric
            )
            LANGUAGE plpgsql
            STABLE
            SECURITY DEFINER
            ROWS {$rows}
            SET search_path = ''
            SET plan_cache_mode = force_custom_plan
            AS \$fn\$
            #variable_conflict use_column
            BEGIN
                RETURN QUERY
                WITH
                wanted_sku AS MATERIALIZED (
                    SELECT coalesce(a.live_sku, w.sku) AS sku
                    FROM unnest(only_skus) AS w(sku)
                    LEFT JOIN catalog.sku_aliases a ON a.map_sku = w.sku
                ),
                line AS MATERIALIZED (
                    SELECT
                        l.shopwired_order_line_id,
                        l.order_external_id,
                        l.placed_at,
                        l.sku,
                        op.external_id AS shopwired_product_id,
                        l.title,
                        l.units,
                        l.net_sales,
                        l.cost,
                        CASE WHEN include_absorbed_delivery_estimate THEN l.absorbed_delivery_estimate ELSE 0 END AS absorbed_delivery_estimate,
                        l.refunds
                    FROM catalog.product_profit_lines_between(placed_from, placed_before) l
                    JOIN shopwired.order_products_resolved op ON op.id = l.shopwired_order_line_id
                    WHERE (only_payment_type IS NULL OR l.payment_type = only_payment_type)
                        AND (only_skus IS NULL OR l.sku IN (SELECT w.sku FROM wanted_sku w))
                ),
                sold_sku AS MATERIALIZED (
                    SELECT DISTINCT ON (l.sku) l.sku, l.shopwired_product_id
                    FROM line l
                    ORDER BY l.sku, l.placed_at DESC, l.shopwired_order_line_id DESC
                ),
                sold_sku_key AS (
                    SELECT DISTINCT ON (lower(s.sku)) lower(s.sku) AS sku_key, s.sku
                    FROM sold_sku s
                    ORDER BY lower(s.sku), s.sku
                ),
                spend AS MATERIALIZED (
                    SELECT coalesce(o.sku, s.sku) AS sku, o.sku IS NOT NULL OR s.is_live AS is_known, sum(s.ad_spend) AS ad_spend
                    FROM catalog.product_ad_spend_between(spend_from, spend_to, ad_platforms, ad_campaign_ids) s
                    LEFT JOIN sold_sku_key o ON o.sku_key = lower(s.sku)
                    GROUP BY 1, 2
                ),
                catalog_sku AS (
                    SELECT DISTINCT ON (t.sku) t.sku, t.shopwired_product_id, t.title
                    FROM (
                        SELECT v.sku, v.product_external_id AS shopwired_product_id, v.variation_title AS title, 1 AS preference
                        FROM catalog.product_variations_view v
                        WHERE v.sku IS NOT NULL
                        UNION ALL
                        SELECT p.sku, p.external_id, p.title, 2
                        FROM catalog.products_view p
                        WHERE p.sku IS NOT NULL
                    ) t
                    ORDER BY t.sku, t.preference, t.shopwired_product_id
                )
                SELECT
                    l.shopwired_order_line_id,
                    l.order_external_id,
                    l.placed_at,
                    l.sku,
                    l.shopwired_product_id,
                    l.title,
                    l.units,
                    l.net_sales,
                    l.cost,
                    l.absorbed_delivery_estimate,
                    l.refunds,
                    0::numeric
                FROM line l
                UNION ALL
                SELECT
                    NULL,
                    NULL,
                    NULL,
                    s.sku,
                    coalesce(o.shopwired_product_id, c.shopwired_product_id),
                    c.title::text,
                    0,
                    0,
                    0,
                    0,
                    0,
                    s.ad_spend
                FROM spend s
                LEFT JOIN sold_sku o ON o.sku = s.sku
                LEFT JOIN catalog_sku c ON c.sku = s.sku
                WHERE NOT s.is_known
                    OR ((only_skus IS NULL OR s.sku IN (SELECT w.sku FROM wanted_sku w)) AND (o.sku IS NOT NULL OR s.ad_spend > 0));
            END
            \$fn\$
            SQL);

        DB::statement('COMMENT ON FUNCTION ' . self::ENTRIES . <<<'SQL'
             IS
            'What the product profit reports add up: a row per catalog.product_profit_lines_between line, with no ad spend, '
            'and a row per SKU of catalog.product_ad_spend_between, with only ad spend and a null shopwired_order_line_id. '
            'A SKU''s spend goes to the product of its latest sale line, or to its product in the shop when it has no sale. '
            'Spend matching no known SKU has a null shopwired_product_id. Null only_ and ad_ arguments filter nothing; '
            'only_skus takes a renamed SKU as its live one and does not filter the spend matching no known SKU.'
            SQL);
    }

    private function createSkuReport(): void
    {
        $this->createReport(
            function: 'catalog.product_profit_report',
            rowCount: 'sku_count',
            keyColumns: ['sku' => 'text', 'title' => 'text', 'shopwired_product_id' => 'integer'],
            groups: <<<'SQL'
                SELECT
                    e.sku,
                    (array_agg(e.title ORDER BY e.placed_at DESC NULLS LAST, e.shopwired_order_line_id DESC))[1] AS title,
                    (array_agg(e.shopwired_product_id ORDER BY e.placed_at DESC NULLS LAST, e.shopwired_order_line_id DESC))[1] AS shopwired_product_id,
                    {figures}
                FROM entry e
                WHERE e.shopwired_product_id IS NOT NULL
                GROUP BY e.sku
                SQL,
            sorts: self::SKU_REPORT_SORTS,
            tieBreak: 'CASE WHEN sort_by = \'sku\' AND sort_direction = ' . self::DESCENDING . ' THEN r.sku END DESC, r.sku ASC',
        );

        DB::statement('COMMENT ON FUNCTION ' . self::SKU_REPORT . <<<'SQL'
             IS
            'One page of the product profit report: a row per SKU over catalog.product_profit_entries_between, each row also '
            'holding the totals over every page. A page past the last is one row of totals with a null sku. '
            'shopwired_product_id: the product of the SKU''s latest sale line, or its product in the shop when it has no '
            'sale. A SKU known to the shop with spend above zero and no sales has a row of its own; spend matching no known '
            'SKU is unattributed_ad_spend, outside profit.'
            SQL);
    }

    private function createProductReport(): void
    {
        $this->createReport(
            function: 'catalog.product_profit_report_by_product',
            rowCount: 'product_count',
            keyColumns: ['shopwired_product_id' => 'integer', 'title' => 'text', 'sku_count' => 'bigint'],
            groups: <<<'SQL'
                SELECT
                    e.shopwired_product_id,
                    coalesce(
                        min(p.title),
                        (array_agg(e.title ORDER BY e.placed_at DESC NULLS LAST, e.shopwired_order_line_id DESC))[1]
                    ) AS title,
                    count(DISTINCT e.sku) FILTER (WHERE e.shopwired_order_line_id IS NOT NULL) AS sku_count,
                    {figures}
                FROM entry e
                LEFT JOIN (
                    -- intentional: grouped, as the view can repeat a product and a repeat would double the sums.
                    SELECT v.external_id, min(v.title) AS title
                    FROM catalog.products_view v
                    GROUP BY v.external_id
                ) p ON p.external_id = e.shopwired_product_id
                WHERE e.shopwired_product_id IS NOT NULL
                GROUP BY e.shopwired_product_id
                SQL,
            sorts: self::PRODUCT_REPORT_SORTS,
            tieBreak: 'r.shopwired_product_id ASC',
        );

        DB::statement('COMMENT ON FUNCTION ' . self::PRODUCT_REPORT . <<<'SQL'
             IS
            'One page of the product profit report by product: a row per ShopWired product over '
            'catalog.product_profit_entries_between, each row also holding the totals over every page, which are those of '
            'catalog.product_profit_report. A page past the last is one row of totals with a null shopwired_product_id. '
            'title: the product''s title in the shop, or its latest sale line''s when it is gone. sku_count: SKUs sold, so 0 '
            'for a product with only ad spend. ad_spend is rounded once per product, so rows can differ from the total, '
            'which adds up rounded SKUs, by pennies.'
            SQL);
    }

    /**
     * @param array<string, string> $keyColumns the row's own columns and their types
     * @param array<string, string|null> $sorts the row value each sort_by sorts on; null when the tie-break sorts it
     */
    private function createReport(string $function, string $rowCount, array $keyColumns, string $groups, array $sorts, string $tieBreak): void
    {
        $ascending = self::ASCENDING;
        $descending = self::DESCENDING;
        $keyColumn = array_key_first($keyColumns);
        $keyDeclarations = '';
        $keySelects = '';
        foreach ($keyColumns as $column => $type) {
            $keyDeclarations .= "{$column} {$type},\n                ";
            $keySelects .= "p.{$column}::{$type},\n                    ";
        }
        $sortFields = "'" . implode("', '", array_keys($sorts)) . "'";
        $sortValues = '';
        foreach (array_filter($sorts) as $field => $value) {
            $sortValues .= "WHEN '{$field}' THEN {$value} ";
        }
        $figures = $this->figures();
        $groups = strtr($groups, ['{figures}' => $figures . ",\n                    round(sum(e.ad_spend), 2) AS ad_spend"]);

        DB::statement(<<<SQL
            CREATE FUNCTION {$function}(
                placed_from timestamptz,
                placed_before timestamptz,
                spend_from date,
                spend_to date,
                only_payment_type text,
                include_absorbed_delivery_estimate boolean,
                only_skus text[],
                ad_platforms text[],
                ad_campaign_ids bigint[],
                sort_by text,
                sort_direction text,
                page_size bigint,
                page_offset bigint
            )
            RETURNS TABLE (
                {$rowCount} bigint,
                total_orders bigint,
                total_units bigint,
                total_net_sales text,
                total_cost text,
                total_absorbed_delivery_estimate text,
                total_refunds text,
                total_ad_spend text,
                total_profit text,
                total_margin_pct text,
                total_lines_without_cost bigint,
                unattributed_ad_spend text,
                {$keyDeclarations}orders bigint,
                units bigint,
                net_sales text,
                cost text,
                absorbed_delivery_estimate text,
                refunds text,
                ad_spend text,
                profit text,
                margin_pct text,
                lines_without_cost bigint
            )
            LANGUAGE plpgsql
            STABLE
            SECURITY DEFINER
            SET search_path = ''
            SET plan_cache_mode = force_custom_plan
            AS \$fn\$
            #variable_conflict use_column
            BEGIN
                IF (sort_by IN ({$sortFields}) AND sort_direction IN ({$ascending}, {$descending})) IS NOT TRUE THEN
                    RAISE EXCEPTION 'Unknown sort: % %', sort_by, sort_direction USING ERRCODE = 'invalid_parameter_value';
                END IF;

                RETURN QUERY
                WITH
                entry AS MATERIALIZED (
                    SELECT e.*
                    FROM catalog.product_profit_entries_between(
                        placed_from, placed_before, spend_from, spend_to, only_payment_type,
                        include_absorbed_delivery_estimate, only_skus, ad_platforms, ad_campaign_ids
                    ) e
                ),
                grouped AS (
                    {$groups}
                ),
                report_row AS MATERIALIZED (
                    SELECT g.*, p.profit, round(p.profit * 100 / nullif(g.net_sales, 0), 2) AS margin_pct
                    FROM grouped g
                    CROSS JOIN LATERAL (SELECT g.net_sales - g.cost - g.absorbed_delivery_estimate - g.refunds - g.ad_spend AS profit) p
                ),
                positioned AS (
                    SELECT
                        r.*,
                        row_number() OVER (ORDER BY
                            CASE WHEN sort_direction = {$ascending} THEN v.sort_value END ASC NULLS LAST,
                            CASE WHEN sort_direction = {$descending} THEN v.sort_value END DESC NULLS LAST,
                            {$tieBreak}
                        ) AS position
                    FROM report_row r
                    CROSS JOIN LATERAL (SELECT CASE sort_by {$sortValues}END AS sort_value) v
                ),
                page AS (
                    SELECT p.*
                    FROM positioned p
                    WHERE p.position > page_offset AND p.position <= page_offset + page_size
                ),
                summed AS (
                    SELECT
                        {$figures},
                        -- intentional: rounded per SKU, which has one spend entry, so it is the sum of the SKU report's rows.
                        coalesce(sum(round(e.ad_spend, 2)), 0) AS ad_spend
                    FROM entry e
                    WHERE e.shopwired_product_id IS NOT NULL
                ),
                totals AS (
                    SELECT t.*, p.profit, round(p.profit * 100 / nullif(t.net_sales, 0), 2) AS margin_pct
                    FROM summed t
                    CROSS JOIN LATERAL (SELECT t.net_sales - t.cost - t.absorbed_delivery_estimate - t.refunds - t.ad_spend AS profit) p
                )
                SELECT
                    (SELECT count(*) FROM report_row),
                    t.orders,
                    t.units,
                    t.net_sales::text,
                    t.cost::text,
                    t.absorbed_delivery_estimate::text,
                    t.refunds::text,
                    t.ad_spend::text,
                    t.profit::text,
                    t.margin_pct::text,
                    t.lines_without_cost,
                    (SELECT round(coalesce(sum(e.ad_spend), 0), 2) FROM entry e WHERE e.shopwired_product_id IS NULL)::text,
                    {$keySelects}p.orders,
                    p.units,
                    p.net_sales::text,
                    p.cost::text,
                    p.absorbed_delivery_estimate::text,
                    p.refunds::text,
                    p.ad_spend::text,
                    p.profit::text,
                    p.margin_pct::text,
                    p.lines_without_cost
                FROM totals t
                LEFT JOIN page p ON true
                ORDER BY p.position;
            END
            \$fn\$
            SQL);
    }

    /** The figures of any set of entries; ad spend is left out, as rows and totals round it differently. */
    private function figures(): string
    {
        return <<<'SQL'
            count(DISTINCT e.order_external_id) AS orders,
                    coalesce(sum(e.units), 0) AS units,
                    round(coalesce(sum(e.net_sales), 0), 2) AS net_sales,
                    round(coalesce(sum(e.cost), 0), 2) AS cost,
                    round(coalesce(sum(e.absorbed_delivery_estimate), 0), 2) AS absorbed_delivery_estimate,
                    round(coalesce(sum(e.refunds), 0), 2) AS refunds,
                    count(*) FILTER (WHERE e.cost IS NULL) AS lines_without_cost
            SQL;
    }
};

<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Lets a spend read for one platform and campaign over a date range use an index rather than scan the whole table.
 * Production already holds a hand-built index on these columns (14/12/2026), under a name no migration records: a
 * valid index on them is kept whatever its name, and an invalid one, left by a cancelled concurrent build, is dropped
 * and rebuilt.
 *
 * @see 2026_12_07_200000_create_marketing_ad_product_daily_spend_table
 */
return new class extends Migration {
    private const string TABLE = 'marketing.ad_product_daily_spend';

    private const string INDEX = 'ad_product_daily_spend_platform_campaign_date_idx';

    /** @var list<string> */
    private const array KEY_COLUMNS = ['platform', 'campaign_id', 'date'];

    public function up(): void
    {
        $existing = $this->indexesOnKeyColumns();

        foreach ($existing as $index) {
            if (! $index->valid) {
                DB::statement('DROP INDEX marketing.' . $this->quoted($index->name));
            }
        }

        if (array_filter($existing, static fn(object $index): bool => $index->valid) !== []) {
            return;
        }

        DB::statement(
            'CREATE INDEX IF NOT EXISTS ' . self::INDEX . ' ON ' . self::TABLE
            . ' (' . implode(', ', self::KEY_COLUMNS) . ')',
        );
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS marketing.' . self::INDEX);
    }

    /**
     * Plain indexes on the table whose key columns are exactly KEY_COLUMNS, in order.
     *
     * @return list<object{name: string, valid: bool}>
     */
    private function indexesOnKeyColumns(): array
    {
        $rows = DB::select(
            'SELECT c.relname AS name, i.indisvalid AS valid
             FROM pg_index i
             JOIN pg_class c ON c.oid = i.indexrelid
             WHERE i.indrelid = ?::regclass
                 AND i.indpred IS NULL
                 AND i.indexprs IS NULL
                 AND i.indnkeyatts = ?
                 AND ARRAY(
                     SELECT pg_get_indexdef(i.indexrelid, k, true) FROM generate_series(1, i.indnkeyatts) k ORDER BY k
                 ) = ?::text[]',
            [self::TABLE, count(self::KEY_COLUMNS), '{' . implode(',', self::KEY_COLUMNS) . '}'],
        );

        return array_map(
            static fn(object $row): object => (object) ['name' => (string) $row->name, 'valid' => (bool) $row->valid],
            $rows,
        );
    }

    private function quoted(string $identifier): string
    {
        return '"' . str_replace('"', '""', $identifier) . '"';
    }
};

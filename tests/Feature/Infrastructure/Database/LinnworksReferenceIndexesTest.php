<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Database;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversNothing]
final class LinnworksReferenceIndexesTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function indexedColumns(): iterable
    {
        yield 'orders.secondary_reference' => ['orders', 'secondary_reference'];
        yield 'orders.reference_num' => ['orders', 'reference_num'];
        yield 'order_returns.fk_new_order_id' => ['order_returns', 'fk_new_order_id'];
    }

    #[Test]
    #[DataProvider('indexedColumns')]
    public function the_column_has_a_single_column_btree_index(string $table, string $column): void
    {
        $indexes = DB::select(
            "SELECT i.indexname
             FROM pg_indexes i
             JOIN pg_class c ON c.relname = i.indexname
             JOIN pg_namespace n ON n.oid = c.relnamespace AND n.nspname = i.schemaname
             JOIN pg_index x ON x.indexrelid = c.oid
             JOIN pg_am am ON am.oid = c.relam
             JOIN pg_attribute a ON a.attrelid = x.indrelid AND a.attnum = x.indkey[0]
             WHERE i.schemaname = 'linnworks' AND i.tablename = ?
               AND am.amname = 'btree' AND x.indnatts = 1 AND a.attname = ?",
            [$table, $column],
        );

        self::assertCount(1, $indexes, "linnworks.{$table} has no single-column btree index on {$column}");
    }
}

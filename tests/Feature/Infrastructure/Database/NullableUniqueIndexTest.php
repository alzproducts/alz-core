<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Database;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Postgres counts every NULL as different, so a unique index on a nullable column lets duplicates in unless it is
 * NULLS NOT DISTINCT or its WHERE clause leaves NULL out.
 */
#[CoversNothing]
final class NullableUniqueIndexTest extends TestCase
{
    use DatabaseTransactions;
    use ReadsApplicationSchemas;

    /** @var array<string, string> each index allowed to stay silent about NULL, and why */
    private const array EXCEPTIONS = [
        'catalog.catalog_product_images_shop_copy_key_unique' => 'NULL means no shop copy yet, which many images share',
        'catalog.product_images_product_shopwired_image_unique' => 'NULL means not in ShopWired yet, which many images of a product share',
        'linnworks.linnworks_purchase_order_additional_costs_linnworks_additional_' => 'known bug: COR-249',
        'linnworks.linnworks_purchase_order_extended_properties_row_id_unique' => 'known bug: COR-249',
        'shopwired.order_product_extra_data_oed_eid_vhash_unique' => 'its key turns a NULL variation_hash into an empty string',
    ];

    private const string FIX = 'Make the column NOT NULL, or say what NULL means: NULLS NOT DISTINCT (->nullsNotDistinct()) for one NULL, WHERE column IS NOT NULL for any number. Otherwise list the index in EXCEPTIONS with the reason.';

    // intentional: pg_depend names the columns inside an expression or predicate too, so the key positions narrow it to the key.
    private const string SILENT_SQL = <<<'SQL'
        SELECT DISTINCT format('%I.%I', n.nspname, c.relname) AS name
        FROM pg_index i
        JOIN pg_class c ON c.oid = i.indexrelid
        JOIN pg_class t ON t.oid = i.indrelid AND t.relkind IN ('r', 'p')
        JOIN pg_namespace n ON n.oid = c.relnamespace
        CROSS JOIN generate_series(1, i.indnkeyatts) AS k(position)
        JOIN pg_attribute a ON a.attrelid = i.indrelid AND a.attnum > 0 AND NOT a.attnotnull AND NOT a.attisdropped
        CROSS JOIN LATERAL (SELECT coalesce(pg_get_expr(i.indpred, i.indrelid), '') AS text) AS predicate
        WHERE i.indisunique
            AND NOT i.indisprimary
            AND NOT i.indnullsnotdistinct
            AND CASE WHEN i.indkey[k.position - 1] = 0
                THEN pg_get_indexdef(i.indexrelid, k.position, false) ~ ('(^|\W)' || quote_ident(a.attname) || '(\W|$)')
                ELSE i.indkey[k.position - 1] = a.attnum
            END
            AND NOT (
                strpos(predicate.text, format('(%I IS NOT NULL)', a.attname)) > 0
                AND predicate.text !~ '\mOR\M|\mNOT \('
            )
            AND
        SQL . ' ' . self::IS_APPLICATION_SCHEMA . ' ORDER BY 1';

    /** @var list<string> */
    protected array $connectionsToTransact = ['pgsql'];

    /** @return iterable<string, array{string}> */
    public static function silentIndexes(): iterable
    {
        yield 'a nullable column' => ['(code)'];
        yield 'a nullable column beside a required one' => ['(id, code)'];
        yield 'an expression on a nullable column' => ['(lower(code))'];
        yield 'an expression on a column whose name needs quotes' => ['(lower("position"))'];
        yield 'a WHERE clause about another column' => ['(code) WHERE site IS NOT NULL'];
        yield 'a WHERE clause that lets NULL back in' => ['(code) WHERE code IS NOT NULL OR site IS NOT NULL'];
        yield 'one of two nullable columns left out' => ['(code, site) WHERE code IS NOT NULL'];
    }

    /** @return iterable<string, array{string}> */
    public static function clearIndexes(): iterable
    {
        yield 'a required column' => ['(id)'];
        yield 'a nullable column outside the key' => ['(id) INCLUDE (code)'];
        yield 'one NULL allowed' => ['(code) NULLS NOT DISTINCT'];
        yield 'NULL left out' => ['(code) WHERE code IS NOT NULL'];
        yield 'NULL left out of both columns' => ['(code, site) WHERE code IS NOT NULL AND site IS NOT NULL'];
    }

    #[Test]
    public function every_unique_index_says_what_null_means_or_is_listed(): void
    {
        self::assertSame(\array_keys(self::EXCEPTIONS), self::silent(), self::FIX . ' A listed index that is no longer found must leave the list.');
    }

    #[Test]
    #[DataProvider('silentIndexes')]
    public function an_index_silent_about_null_is_found(string $definition): void
    {
        self::createIndex($definition);

        self::assertContains('null_fixture.notes_unique', self::silent());
    }

    #[Test]
    #[DataProvider('clearIndexes')]
    public function an_index_that_says_what_null_means_passes(string $definition): void
    {
        self::createIndex($definition);

        self::assertNotContains('null_fixture.notes_unique', self::silent());
    }

    private static function createIndex(string $definition): void
    {
        DB::statement('CREATE SCHEMA null_fixture');
        DB::statement('CREATE TABLE null_fixture.notes (id bigint NOT NULL, code text, site text, "position" text)');
        DB::statement("CREATE UNIQUE INDEX notes_unique ON null_fixture.notes {$definition}");
    }

    /** @return list<string> */
    private static function silent(): array
    {
        /** @var list<string> */
        return \array_column(DB::select(self::SILENT_SQL), 'name');
    }
}

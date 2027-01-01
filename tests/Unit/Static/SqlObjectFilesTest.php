<?php

declare(strict_types=1);

namespace Tests\Unit\Static;

use App\DevTools\PHPStan\Rules\Architecture\RawShopwiredTableReadRule;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\Unit\Static\Support\MigrationFileNameCheck;
use Tests\Unit\Static\Support\MigrationSqlObjectCheck;
use Tests\Unit\Static\Support\MigrationSqlObjectReadCheck;
use Tests\Unit\Static\Support\SqlFileRawTableReadCheck;
use Tests\Unit\Static\Support\SqlObjectFileShapeCheck;
use Tests\Unit\Static\Support\TrackedFiles;

#[CoversNothing]
#[Group('repo-static')]
final class SqlObjectFilesTest extends TestCase
{
    #[Test]
    public function a_file_reading_a_raw_shopwired_table_needs_a_listed_reason(): void
    {
        self::assertSame([], SqlFileRawTableReadCheck::violations($this->contents(...SqlFileRawTableReadCheck::DIRECTORIES)));

        self::assertSame(
            ['database/views/catalog.t_raw.sql reads the raw table shopwired.orders: read ' . RawShopwiredTableReadRule::CANONICAL_SOURCES['shopwired.orders'] . ', or give the reason in SqlFileRawTableReadCheck::REASONS'],
            SqlFileRawTableReadCheck::violations([
                'database/views/catalog.t_raw.sql' => 'CREATE VIEW catalog.t_raw AS SELECT id FROM shopwired.orders;',
                'database/views/catalog.t_canonical.sql' => 'CREATE VIEW catalog.t_canonical AS SELECT id FROM shopwired.orders_deduplicated;',
                'database/views/catalog.sku_aliases.sql' => 'CREATE VIEW catalog.sku_aliases AS SELECT sku FROM shopwired.products;',
            ]),
        );
    }

    #[Test]
    public function a_listed_reason_for_a_file_reading_no_raw_table_is_refused(): void
    {
        self::assertSame(
            ['database/views/catalog.sku_aliases.sql reads no raw table: remove its SqlFileRawTableReadCheck::REASONS entry'],
            SqlFileRawTableReadCheck::violations([
                'database/views/catalog.sku_aliases.sql' => 'CREATE VIEW catalog.sku_aliases AS SELECT sku FROM catalog.products_view;',
            ]),
        );
    }

    #[Test]
    public function every_file_creates_its_object_then_sets_its_full_access(): void
    {
        self::assertSame([], SqlObjectFileShapeCheck::violations($this->contents(...SqlFileRawTableReadCheck::DIRECTORIES)));
    }

    /** @return iterable<string, array{string}> */
    public static function misshapenViews(): iterable
    {
        $create = 'CREATE VIEW catalog.t_view AS SELECT 1 AS id;';
        $revoke = 'REVOKE ALL ON catalog.t_view FROM PUBLIC, anon, authenticated, service_role;';
        $grant = 'GRANT SELECT ON catalog.t_view TO authenticated;';

        yield 'create or replace' => ["CREATE OR REPLACE VIEW catalog.t_view AS SELECT 1 AS id; {$revoke} {$grant}"];
        yield 'no revoke' => ["{$create} {$grant}"];
        yield 'a revoke that leaves a role out' => ["{$create} REVOKE ALL ON catalog.t_view FROM PUBLIC, anon, authenticated; {$grant}"];
        yield 'a revoke only in a comment' => ["{$create} -- {$revoke}\n{$grant}"];
        yield 'grant before revoke' => ["{$create} {$grant} {$revoke}"];
        yield 'comment after the access' => ["{$create} {$revoke} {$grant} COMMENT ON VIEW catalog.t_view IS 'x';"];
        yield 'comment on another object' => ["{$create} COMMENT ON VIEW catalog.other IS 'x'; {$revoke} {$grant}"];
        yield 'access to another object' => ["{$create} {$revoke} GRANT SELECT ON catalog.other TO authenticated;"];
    }

    #[Test]
    #[DataProvider('misshapenViews')]
    public function a_misshapen_file_is_refused(string $sql): void
    {
        $violations = SqlObjectFileShapeCheck::violations(['database/views/catalog.t_view.sql' => $sql]);

        self::assertCount(1, $violations);
        self::assertStringStartsWith('database/views/catalog.t_view.sql must hold a plain CREATE', $violations[0]);
    }

    #[Test]
    public function a_file_that_grants_the_agent_role_access_is_refused(): void
    {
        self::assertSame(
            ['database/functions/catalog.t_between.sql names agent_readonly: its access belongs in database/agent-read/grants.sql'],
            SqlObjectFileShapeCheck::violations([
                'database/functions/catalog.t_between.sql' => <<<'SQL'
                    CREATE FUNCTION catalog.t_between(a int) RETURNS int LANGUAGE sql AS $$ SELECT 1; $$;
                    COMMENT ON FUNCTION catalog.t_between(int) IS 'One; always.';
                    REVOKE ALL ON FUNCTION catalog.t_between FROM PUBLIC, anon, authenticated, service_role;
                    GRANT EXECUTE ON FUNCTION catalog.t_between TO agent_readonly;
                    SQL,
            ]),
        );
    }

    #[Test]
    public function a_new_migration_may_not_read_a_view_or_function_that_has_a_file(): void
    {
        $objects = TrackedFiles::list(\base_path(), ...SqlFileRawTableReadCheck::DIRECTORIES);
        self::assertSame([], MigrationSqlObjectReadCheck::violations($this->contents(MigrationFileNameCheck::DIRECTORY), $objects));

        $read = "<?php DB::statement('INSERT INTO catalog.t (id) SELECT id FROM catalog.products_view');";

        self::assertSame(
            ['database/migrations/2026_12_28_100001_seed_catalog_t.php names database/views/catalog.products_view.sql, which a fresh build creates only after every migration: read its tables instead'],
            MigrationSqlObjectReadCheck::violations([
                'database/migrations/2026_12_28_100001_seed_catalog_t.php' => $read,
                'database/migrations/2026_12_28_100000_seed_catalog_t.php' => $read,
                'database/migrations/2026_12_28_100002_seed_catalog_t.php' => "<?php // unlike catalog.products_view\nDB::statement('SELECT id FROM shopwired.products');",
                'database/migrations/2026_12_28_100004_seed_catalog_t.php' => "<?php DB::statement(<<<'SQL'\n    -- unlike catalog.products_view\n    SELECT id FROM shopwired.products\n    SQL);",
                'database/migrations/2026_12_28_100003_seed_catalog_t.php' => "<?php DB::statement('SELECT id FROM catalog.products_view_archive');",
            ], $objects),
        );
    }

    #[Test]
    public function a_new_migration_may_not_create_a_view_or_query_function(): void
    {
        self::assertSame([], MigrationSqlObjectCheck::violations($this->contents(MigrationFileNameCheck::DIRECTORY)));

        $violations = MigrationSqlObjectCheck::violations([
            'database/migrations/view.php' => "<?php DB::statement('CREATE OR REPLACE VIEW catalog.t_view AS SELECT 1');",
            'database/migrations/function.php' => "<?php DB::unprepared(<<<'SQL'\nCREATE FUNCTION catalog.t_between(a int)\nRETURNS int LANGUAGE sql AS 'SELECT 1'\nSQL);",
            'database/migrations/built_name.php' => '<?php DB::statement("CREATE VIEW {$name} AS SELECT 1");',
            'database/migrations/trigger.php' => "<?php DB::statement('CREATE FUNCTION catalog.t_trigger() RETURNS trigger LANGUAGE plpgsql AS \$\$ BEGIN RETURN NEW; END \$\$');",
            'database/migrations/access.php' => "<?php DB::statement('CREATE FUNCTION utils.t_check() RETURNS boolean LANGUAGE sql AS \$\$ SELECT true \$\$');",
            'database/migrations/comment.php' => "<?php // CREATE VIEW catalog.t_view is in its own file\n",
            'database/migrations/' . MigrationSqlObjectCheck::CREATED_BEFORE_FILES[0] => "<?php DB::statement('CREATE VIEW catalog.t_view AS SELECT 1');",
        ]);

        self::assertCount(3, $violations);
        self::assertStringContainsString('view.php creates a view or query function: put its SQL in database/views/catalog.t_view.sql', $violations[0]);
        self::assertStringContainsString('function.php creates a view or query function: put its SQL in database/functions/catalog.t_between.sql', $violations[1]);
        self::assertStringContainsString('built_name.php creates a view or query function', $violations[2]);
    }

    #[Test]
    public function an_empty_listing_fails_closed(): void
    {
        self::assertSame(['the file listing is empty'], MigrationSqlObjectCheck::violations([]));
        self::assertSame(['the file listing is empty'], SqlFileRawTableReadCheck::violations([]));
        self::assertSame(['the file listing is empty'], SqlObjectFileShapeCheck::violations([]));
        self::assertSame(['the file listing is empty'], MigrationSqlObjectReadCheck::violations([], []));
    }

    /** @return array<string, string> */
    private function contents(string ...$directories): array
    {
        $contents = [];

        foreach (TrackedFiles::list(\base_path(), ...$directories) as $path) {
            $contents[$path] = (string) \file_get_contents(\base_path($path));
        }

        return $contents;
    }
}

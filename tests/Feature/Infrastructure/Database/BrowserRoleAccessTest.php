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
 * A table the browser roles can reach must have row-level security. A materialized view and a foreign table cannot
 * have it, so those roles must not reach one at all.
 */
#[CoversNothing]
final class BrowserRoleAccessTest extends TestCase
{
    use DatabaseTransactions;
    use ReadsApplicationSchemas;

    private const string FIX = 'Revoke the role\'s rights on the table, or run ALTER TABLE ... ENABLE ROW LEVEL SECURITY and add a policy for it.';

    private const string UNPROTECTED_SQL = <<<'SQL'
        SELECT r.role || ' reaches ' || format('%I.%I', n.nspname, c.relname) AS reached
        FROM pg_class c
        JOIN pg_namespace n ON n.oid = c.relnamespace
        CROSS JOIN (VALUES ('anon'::name), ('authenticated'::name)) AS r(role)
        WHERE c.relkind IN ('r', 'p', 'm', 'f')
            AND NOT c.relrowsecurity
            AND has_schema_privilege(r.role, n.oid, 'USAGE')
            AND (
                has_table_privilege(r.role, c.oid, 'SELECT, INSERT, UPDATE, DELETE, TRUNCATE, REFERENCES, TRIGGER, MAINTAIN')
                OR has_any_column_privilege(r.role, c.oid, 'SELECT, INSERT, UPDATE, REFERENCES')
            )
            AND
        SQL . ' ' . self::IS_APPLICATION_SCHEMA . ' ORDER BY 1';

    /** @var list<string> */
    protected array $connectionsToTransact = ['pgsql'];

    /** @return iterable<string, array{string, string}> */
    public static function grants(): iterable
    {
        yield 'anon, by name' => ['anon', 'GRANT SELECT ON browser_fixture.notes TO anon'];
        yield 'authenticated, by name' => ['authenticated', 'GRANT INSERT ON browser_fixture.notes TO authenticated'];
        yield 'authenticated, one column' => ['authenticated', 'GRANT SELECT (body) ON browser_fixture.notes TO authenticated'];
    }

    #[Test]
    public function no_application_table_is_open_to_a_browser_role(): void
    {
        self::assertSame([], self::unprotected(), self::FIX);
    }

    #[Test]
    #[DataProvider('grants')]
    public function a_table_open_to_a_browser_role_is_found_in_a_new_schema(string $role, string $grant): void
    {
        self::createReachableTable($role, $grant);

        self::assertSame(["{$role} reaches browser_fixture.notes"], self::unprotected());
    }

    #[Test]
    public function a_right_given_to_everyone_is_found_for_both_roles(): void
    {
        self::createReachableTable('PUBLIC', 'GRANT SELECT ON browser_fixture.notes TO PUBLIC');

        self::assertSame(['anon reaches browser_fixture.notes', 'authenticated reaches browser_fixture.notes'], self::unprotected());
    }

    #[Test]
    public function row_level_security_protects_the_table(): void
    {
        self::createReachableTable('anon', 'GRANT SELECT ON browser_fixture.notes TO anon');
        DB::statement('ALTER TABLE browser_fixture.notes ENABLE ROW LEVEL SECURITY');

        self::assertSame([], self::unprotected());
    }

    private static function createReachableTable(string $role, string $grant): void
    {
        DB::statement('CREATE SCHEMA browser_fixture');
        DB::statement('CREATE TABLE browser_fixture.notes (id bigint PRIMARY KEY, body text)');
        DB::statement("GRANT USAGE ON SCHEMA browser_fixture TO {$role}");
        DB::statement($grant);
    }

    /** @return list<string> */
    private static function unprotected(): array
    {
        /** @var list<string> */
        return \array_column(DB::select(self::UNPROTECTED_SQL), 'reached');
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Database\AgentRead;

use Illuminate\Database\Connection;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversNothing]
final class PrivilegeAuditSchemaUsageTest extends TestCase
{
    use DatabaseTransactions;

    /** @var list<string> */
    protected array $connectionsToTransact = ['pgsql'];

    private const string ROLE = 'agent_readonly';

    private const string SCHEMA = 'privilege_audit_probe';

    #[Test]
    public function usage_on_a_schema_that_holds_no_objects_is_not_reported(): void
    {
        $this->createProbeSchema();

        self::assertSame([], $this->auditRowsForTheProbeSchema());
    }

    #[Test]
    public function default_privileges_do_not_count_as_an_object_in_the_schema(): void
    {
        $this->createProbeSchema();
        $this->db()->statement('ALTER DEFAULT PRIVILEGES IN SCHEMA ' . self::SCHEMA . ' GRANT SELECT ON TABLES TO PUBLIC');

        self::assertSame([], $this->auditRowsForTheProbeSchema());
    }

    #[Test]
    #[DataProvider('schemaObjects')]
    public function usage_on_a_schema_that_holds_an_object_is_reported(string $createObject): void
    {
        $this->createProbeSchema();
        $this->db()->statement(\sprintf($createObject, self::SCHEMA . '.probe'));

        self::assertContains('schema | ' . self::SCHEMA . ' | USAGE', $this->auditRowsForTheProbeSchema());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function schemaObjects(): iterable
    {
        yield 'a table' => ['CREATE TABLE %s (id integer)'];
        yield 'a function' => ["CREATE FUNCTION %s() RETURNS integer LANGUAGE sql AS 'SELECT 1'"];
        yield 'an enum type' => ["CREATE TYPE %s AS ENUM ('a')"];
        yield 'a collation' => ['CREATE COLLATION %s FROM "C"'];
        yield 'a text search dictionary' => ['CREATE TEXT SEARCH DICTIONARY %s (TEMPLATE = pg_catalog.simple)'];
    }

    private function createProbeSchema(): void
    {
        $this->db()->statement('CREATE SCHEMA ' . self::SCHEMA);
        $this->db()->statement('GRANT USAGE ON SCHEMA ' . self::SCHEMA . ' TO PUBLIC');
    }

    /**
     * Runs the audit file as the Agent database login, the way CI does; the test transaction undoes the role grant.
     *
     * @return list<string> "kind | object | privilege" rows whose object is the probe schema or sits inside it
     */
    private function auditRowsForTheProbeSchema(): array
    {
        $audit = \file_get_contents(\base_path('database/agent-read/privilege-audit.sql'));
        self::assertIsString($audit);

        $this->db()->statement('GRANT ' . self::ROLE . ' TO CURRENT_USER WITH SET TRUE');
        $this->db()->statement('SET LOCAL ROLE ' . self::ROLE);
        $rows = $this->db()->select($audit);
        $this->db()->statement('RESET ROLE');

        return \array_values(\array_filter(
            \array_map(static fn(object $row): string => "{$row->kind} | {$row->object} | {$row->privilege}", $rows),
            static fn(string $row): bool => \str_contains($row, self::SCHEMA),
        ));
    }

    private function db(): Connection
    {
        $db = DB::connection('pgsql');
        self::assertInstanceOf(Connection::class, $db);

        return $db;
    }
}

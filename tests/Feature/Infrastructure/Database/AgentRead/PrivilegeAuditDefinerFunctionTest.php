<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Database\AgentRead;

use Illuminate\Database\Connection;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversNothing]
final class PrivilegeAuditDefinerFunctionTest extends TestCase
{
    use DatabaseTransactions;

    /** @var list<string> */
    protected array $connectionsToTransact = ['pgsql'];

    private const string ROLE = 'agent_readonly';

    private const string SCHEMA = 'privilege_audit_definer_probe';

    private const string FUNCTION = self::SCHEMA . '.probe()';

    #[Test]
    public function a_definer_function_granted_to_the_role_directly_is_not_reported(): void
    {
        $this->createProbeFunction();
        $this->db()->statement('REVOKE ALL ON FUNCTION ' . self::FUNCTION . ' FROM PUBLIC');
        $this->db()->statement('GRANT EXECUTE ON FUNCTION ' . self::FUNCTION . ' TO ' . self::ROLE);

        self::assertSame([], $this->auditRowsForTheProbeFunction());
    }

    #[Test]
    public function a_definer_function_left_to_public_is_reported(): void
    {
        $this->createProbeFunction();

        self::assertSame(
            ['security definer function | ' . self::FUNCTION . ' | EXECUTE'],
            $this->auditRowsForTheProbeFunction(),
        );
    }

    #[Test]
    public function a_definer_function_public_still_executes_is_reported_despite_a_direct_grant(): void
    {
        $this->createProbeFunction();
        $this->db()->statement('GRANT EXECUTE ON FUNCTION ' . self::FUNCTION . ' TO ' . self::ROLE);

        self::assertSame(
            ['security definer function | ' . self::FUNCTION . ' | EXECUTE'],
            $this->auditRowsForTheProbeFunction(),
        );
    }

    #[Test]
    public function a_definer_function_granted_directly_in_a_schema_used_through_public_is_reported(): void
    {
        $this->createProbeFunction(schemaGrantee: 'PUBLIC');
        $this->db()->statement('REVOKE ALL ON FUNCTION ' . self::FUNCTION . ' FROM PUBLIC');
        $this->db()->statement('GRANT EXECUTE ON FUNCTION ' . self::FUNCTION . ' TO ' . self::ROLE);

        self::assertSame(
            ['security definer function | ' . self::FUNCTION . ' | EXECUTE'],
            $this->auditRowsForTheProbeFunction(),
        );
    }

    private function createProbeFunction(string $schemaGrantee = self::ROLE): void
    {
        $this->db()->statement('CREATE SCHEMA ' . self::SCHEMA);
        $this->db()->statement('GRANT USAGE ON SCHEMA ' . self::SCHEMA . ' TO ' . $schemaGrantee);
        $this->db()->statement(
            'CREATE FUNCTION ' . self::FUNCTION . " RETURNS integer LANGUAGE sql SECURITY DEFINER SET search_path = '' AS 'SELECT 1'",
        );
    }

    /**
     * Runs the audit file as the Agent database login, the way CI does; the test transaction undoes the role grant.
     *
     * @return list<string> "kind | object | privilege" rows naming the probe function
     */
    private function auditRowsForTheProbeFunction(): array
    {
        $audit = \file_get_contents(\base_path('database/agent-read/privilege-audit.sql'));
        self::assertIsString($audit);

        $this->db()->statement('GRANT ' . self::ROLE . ' TO CURRENT_USER WITH SET TRUE');
        $this->db()->statement('SET LOCAL ROLE ' . self::ROLE);
        $rows = $this->db()->select($audit);
        $this->db()->statement('RESET ROLE');

        return \array_values(\array_filter(
            \array_map(static fn(object $row): string => "{$row->kind} | {$row->object} | {$row->privilege}", $rows),
            static fn(string $row): bool => \str_contains($row, self::FUNCTION),
        ));
    }

    private function db(): Connection
    {
        $db = DB::connection('pgsql');
        self::assertInstanceOf(Connection::class, $db);

        return $db;
    }
}

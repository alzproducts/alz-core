<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Database\AgentRead;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversNothing]
final class LinnworksCompositeDefinitionsGrantTest extends TestCase
{
    #[Test]
    public function the_agent_read_role_can_select_every_composite_definition_column(): void
    {
        $db = DB::connection('pgsql');
        $this->assertInstanceOf(Connection::class, $db);

        $columns = \array_map(static fn(object $row): array => [(string) $row->column_name, (bool) $row->readable], $db->select(
            "SELECT column_name, has_column_privilege('agent_readonly', 'linnworks.composite_definitions', column_name, 'SELECT') AS readable
             FROM information_schema.columns
             WHERE table_schema = 'linnworks' AND table_name = 'composite_definitions'
             ORDER BY column_name",
        ));

        $this->assertNotSame([], $columns);
        $this->assertSame([], \array_values(\array_filter($columns, static fn(array $c): bool => !$c[1])));
    }

    #[Test]
    public function client_roles_can_neither_read_nor_write_the_definitions(): void
    {
        foreach (['authenticated', 'anon'] as $role) {
            foreach (['SELECT', 'INSERT', 'UPDATE', 'DELETE'] as $privilege) {
                $row = DB::selectOne("SELECT has_table_privilege(?, 'linnworks.composite_definitions', ?) AS allowed", [$role, $privilege]);
                $this->assertNotNull($row);
                $this->assertFalse($row->allowed, "{$role} holds {$privilege}");
            }
        }
    }
}

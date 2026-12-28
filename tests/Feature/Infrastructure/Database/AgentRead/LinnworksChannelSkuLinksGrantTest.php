<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Database\AgentRead;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversNothing]
final class LinnworksChannelSkuLinksGrantTest extends TestCase
{
    #[Test]
    public function the_agent_read_role_can_select_every_channel_sku_link_column(): void
    {
        $db = DB::connection('pgsql');
        $this->assertInstanceOf(Connection::class, $db);

        $columns = \array_map(static fn(object $row): array => [(string) $row->column_name, (bool) $row->readable], $db->select(
            "SELECT column_name, has_column_privilege('agent_readonly', 'linnworks.channel_sku_links', column_name, 'SELECT') AS readable
             FROM information_schema.columns
             WHERE table_schema = 'linnworks' AND table_name = 'channel_sku_links'
             ORDER BY column_name",
        ));

        $this->assertNotSame([], $columns);
        $this->assertSame([], \array_values(\array_filter($columns, static fn(array $c): bool => !$c[1])));
    }

    #[Test]
    public function client_roles_can_neither_read_nor_write_the_links(): void
    {
        foreach (['authenticated', 'anon'] as $role) {
            foreach (['SELECT', 'INSERT', 'UPDATE', 'DELETE'] as $privilege) {
                $row = DB::selectOne("SELECT has_table_privilege(?, 'linnworks.channel_sku_links', ?) AS allowed", [$role, $privilege]);
                $this->assertNotNull($row);
                $this->assertFalse($row->allowed, "{$role} holds {$privilege}");
            }
        }
    }
}

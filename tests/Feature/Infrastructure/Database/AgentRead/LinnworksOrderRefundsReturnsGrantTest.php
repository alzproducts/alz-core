<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Database\AgentRead;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

#[CoversNothing]
final class LinnworksOrderRefundsReturnsGrantTest extends TestCase
{
    #[Test]
    #[TestWith(['order_refunds'])]
    #[TestWith(['order_returns'])]
    public function the_agent_read_role_can_select_every_column(string $table): void
    {
        $db = DB::connection('pgsql');
        $this->assertInstanceOf(Connection::class, $db);

        $columns = \array_map(static fn(object $row): array => [(string) $row->column_name, (bool) $row->readable], $db->select(
            "SELECT column_name, has_column_privilege('agent_readonly', 'linnworks.' || table_name, column_name, 'SELECT') AS readable
             FROM information_schema.columns
             WHERE table_schema = 'linnworks' AND table_name = ?
             ORDER BY column_name",
            [$table],
        ));

        $this->assertNotSame([], $columns);
        $this->assertSame([], \array_values(\array_filter($columns, static fn(array $c): bool => !$c[1])));
    }
}

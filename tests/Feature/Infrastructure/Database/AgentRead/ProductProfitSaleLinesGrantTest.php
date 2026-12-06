<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Database\AgentRead;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversNothing]
final class ProductProfitSaleLinesGrantTest extends TestCase
{
    #[Test]
    public function the_agent_read_role_can_select_every_product_profit_sale_lines_column(): void
    {
        $db = DB::connection('pgsql');
        $this->assertInstanceOf(Connection::class, $db);

        $columns = \array_map(static fn(object $row): array => [(string) $row->column_name, (bool) $row->readable], $db->select(
            "SELECT column_name, has_column_privilege('agent_readonly', 'catalog.product_profit_sale_lines', column_name, 'SELECT') AS readable
             FROM information_schema.columns
             WHERE table_schema = 'catalog' AND table_name = 'product_profit_sale_lines'
             ORDER BY column_name",
        ));

        $this->assertNotSame([], $columns);
        $this->assertSame([], \array_values(\array_filter($columns, static fn(array $c): bool => !$c[1])));
    }
}

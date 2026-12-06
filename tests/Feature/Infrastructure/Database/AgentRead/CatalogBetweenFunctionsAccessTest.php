<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Database\AgentRead;

use Illuminate\Database\Connection;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Concerns\SeedsRelatedLinnworksOrders;
use Tests\Support\SameValue;
use Tests\TestCase;

#[CoversNothing]
final class CatalogBetweenFunctionsAccessTest extends TestCase
{
    use DatabaseTransactions;
    use SeedsRelatedLinnworksOrders;

    /** @var list<string> */
    protected array $connectionsToTransact = ['pgsql'];

    /** Each ranged function and the view that wraps it. */
    private const array FUNCTIONS = [
        'shopwired_linnworks_related_orders_between' => 'shopwired_linnworks_related_orders',
        'shopwired_linnworks_order_lines_between' => 'shopwired_linnworks_order_lines',
        'order_line_costs_between' => 'order_line_costs',
    ];

    private int $nextNumOrderId = 950_000_000;

    /** @return array<string, array{string, string}> */
    public static function functions(): array
    {
        $functions = [];
        foreach (self::FUNCTIONS as $function => $view) {
            $functions[$function] = [$function, $view];
        }

        return $functions;
    }

    /** @return array<string, array{string}> */
    public static function functionNames(): array
    {
        $functions = [];
        foreach (\array_keys(self::FUNCTIONS) as $function) {
            $functions[$function] = [$function];
        }

        return $functions;
    }

    /** @return array<string, array{string}> */
    public static function viewReaders(): array
    {
        return [
            'authenticated' => ['authenticated'],
            'service_role' => ['service_role'],
            'agent_readonly' => ['agent_readonly'],
        ];
    }

    #[Test]
    public function the_agent_read_role_reads_a_costed_line_placed_in_range(): void
    {
        $this->shopwiredOrder(2_100_004_001, 5_104_001, placedAt: '2026-10-15 10:00:00+00');
        $lineId = $this->shopwiredLine(2_100_004_001, 'Z4001');
        $this->linnworksItem($this->linnworksOrder('2100004001', 'A5104001'), 'Z4001', '3.0000');
        $sql = 'SELECT shopwired_order_line_id, unit_cost, cost_source
                FROM catalog.order_line_costs_between(?, ?) WHERE shopwired_order_line_id = ?';
        $bindings = ['2026-10-01 00:00:00+01', '2026-11-01 00:00:00+00', $lineId];
        $expected = $this->db()->select($sql, $bindings);

        $this->db()->statement('GRANT agent_readonly TO CURRENT_USER WITH SET TRUE');
        $this->db()->statement('SET LOCAL ROLE agent_readonly');
        $rows = $this->db()->select($sql, $bindings);
        $this->db()->statement('RESET ROLE');

        $this->assertCount(1, $rows);
        SameValue::assert($expected, $rows);
        $this->assertSame('linnworks_despatch', $rows[0]->cost_source);
        $this->assertNotNull($rows[0]->unit_cost);
    }

    #[Test]
    public function a_migrate_with_nothing_pending_restores_the_agent_read_roles_execute(): void
    {
        foreach (\array_keys(self::FUNCTIONS) as $function) {
            $this->db()->statement('REVOKE EXECUTE ON FUNCTION catalog.' . $function . '(timestamptz, timestamptz) FROM agent_readonly');
        }

        Artisan::call('migrate', ['--database' => 'pgsql', '--force' => true]);

        self::assertStringContainsString('Nothing to migrate', Artisan::output());
        $this->db()->statement('GRANT agent_readonly TO CURRENT_USER WITH SET TRUE');
        $this->db()->statement('SET LOCAL ROLE agent_readonly');
        $called = [];
        foreach (\array_keys(self::FUNCTIONS) as $function) {
            $this->db()->select(
                'SELECT * FROM catalog.' . $function . '(?, ?) LIMIT 1',
                ['2026-10-01 00:00:00+01', '2026-11-01 00:00:00+00'],
            );
            $called[] = $function;
        }
        $this->db()->statement('RESET ROLE');

        self::assertSame(\array_keys(self::FUNCTIONS), $called);
    }

    #[Test]
    #[DataProvider('functionNames')]
    public function execute_is_held_by_the_owner_the_api_roles_and_the_agent_read_role_only(string $function): void
    {
        $row = $this->db()->selectOne(
            "SELECT pg_get_userbyid(p.proowner) AS owner,
                    array_to_json(array_agg(DISTINCT
                        CASE WHEN a.grantee = 0 THEN 'PUBLIC' ELSE pg_get_userbyid(a.grantee) END
                        ORDER BY CASE WHEN a.grantee = 0 THEN 'PUBLIC' ELSE pg_get_userbyid(a.grantee) END
                    )) AS grantees
             FROM pg_proc p, aclexplode(coalesce(p.proacl, acldefault('f', p.proowner))) a
             WHERE p.oid = ?::regprocedure AND a.privilege_type = 'EXECUTE'
             GROUP BY p.proowner",
            ['catalog.' . $function . '(timestamptz, timestamptz)'],
        );
        $this->assertNotNull($row);

        $expected = ['agent_readonly', 'authenticated', 'service_role', $row->owner];
        \sort($expected);
        $this->assertSame('postgres', $row->owner);
        $this->assertSame($expected, \json_decode($row->grantees, true));
    }

    #[Test]
    #[DataProvider('functions')]
    public function the_function_returns_exactly_the_columns_granted_on_its_view(string $function, string $view): void
    {
        $result = $this->db()->scalar('SELECT pg_get_function_result(?::regprocedure)', [
            'catalog.' . $function . '(timestamptz, timestamptz)',
        ]);
        $granted = \array_map(static fn(object $column): string => $column->column, $this->db()->select(
            "SELECT a.attname || ' ' || format_type(a.atttypid, a.atttypmod) AS column
             FROM pg_attribute a
             WHERE a.attrelid = ?::regclass AND a.attnum > 0 AND NOT a.attisdropped
                 AND has_column_privilege('agent_readonly', a.attrelid, a.attnum, 'SELECT')
             ORDER BY a.attnum",
            ['catalog.' . $view],
        ));

        $this->assertNotSame([], $granted);
        $this->assertSame('TABLE(' . \implode(', ', $granted) . ')', $result);
    }

    #[Test]
    #[DataProvider('viewReaders')]
    public function the_role_reads_every_column_of_each_wrapper_view(string $role): void
    {
        $this->db()->statement('GRANT ' . $role . ' TO CURRENT_USER WITH SET TRUE');
        $this->db()->statement('SET LOCAL ROLE ' . $role);
        $read = [];
        foreach (self::FUNCTIONS as $view) {
            $columns = \array_column($this->db()->select(
                'SELECT attname FROM pg_attribute WHERE attrelid = ?::regclass AND attnum > 0 AND NOT attisdropped ORDER BY attnum',
                ['catalog.' . $view],
            ), 'attname');
            $this->db()->select('SELECT ' . \implode(', ', $columns) . ' FROM catalog.' . $view . ' LIMIT 1');
            $read[$view] = \count($columns);
        }
        $this->db()->statement('RESET ROLE');

        $this->assertSame(
            ['shopwired_linnworks_related_orders' => 5, 'shopwired_linnworks_order_lines' => 3, 'order_line_costs' => 3],
            $read,
        );
    }

    private function db(): Connection
    {
        $db = DB::connection('pgsql');
        self::assertInstanceOf(Connection::class, $db);

        return $db;
    }
}

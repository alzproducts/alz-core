<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Database\AgentRead;

use App\Infrastructure\Database\AgentRead\Listeners\RunAgentReadGrantsListener;
use Illuminate\Database\Connection;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(RunAgentReadGrantsListener::class)]
final class RunAgentReadGrantsListenerTest extends TestCase
{
    use DatabaseTransactions;

    /** @var list<string> */
    protected array $connectionsToTransact = ['pgsql'];

    private const string ROLE = 'agent_readonly';

    private const string VIEW = 'catalog.products_with_changed_ratings';

    #[Test]
    public function a_migrate_with_nothing_pending_restores_the_grants_of_the_fresh_migrate(): void
    {
        $fresh = $this->readableColumns();
        self::assertContains('shopwired.products.title', $fresh);
        self::assertNotContains('shopwired.customers.email', $fresh);
        self::assertNotSame([], \array_filter($fresh, static fn(string $c): bool => \str_starts_with($c, self::VIEW . '.')));

        $this->db()->statement('REVOKE SELECT (title) ON shopwired.products FROM ' . self::ROLE);
        $this->db()->statement('GRANT SELECT (email) ON shopwired.customers TO ' . self::ROLE);
        $this->recreateView(self::VIEW);
        $drifted = $this->readableColumns();
        self::assertNotContains('shopwired.products.title', $drifted);
        self::assertContains('shopwired.customers.email', $drifted);
        self::assertSame([], \array_filter($drifted, static fn(string $c): bool => \str_starts_with($c, self::VIEW . '.')));

        Artisan::call('migrate', ['--database' => 'pgsql', '--force' => true]);

        self::assertStringContainsString('Nothing to migrate', Artisan::output());
        self::assertSame($fresh, $this->readableColumns());
    }

    private function recreateView(string $view): void
    {
        $definition = $this->db()->selectOne('SELECT pg_get_viewdef(CAST(? AS regclass)) AS sql', [$view]);
        self::assertNotNull($definition);

        $this->db()->statement("DROP VIEW {$view}");
        $this->db()->statement("CREATE VIEW {$view} AS {$definition->sql}");
    }

    /**
     * @return list<string> schema.relation.column the role holds SELECT on, outside the system schemas
     */
    private function readableColumns(): array
    {
        return \array_map(static fn(object $row): string => (string) $row->name, $this->db()->select(
            "SELECT n.nspname || '.' || c.relname || '.' || a.attname AS name
             FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
             JOIN pg_attribute a ON a.attrelid = c.oid AND a.attnum > 0 AND NOT a.attisdropped
             WHERE n.nspname NOT IN ('pg_catalog', 'information_schema') AND n.nspname NOT LIKE 'pg\\_%'
               AND c.relkind IN ('r', 'v', 'm', 'p', 'f')
               AND has_column_privilege(?, c.oid, a.attnum, 'SELECT')
             ORDER BY 1",
            [self::ROLE],
        ));
    }

    private function db(): Connection
    {
        $db = DB::connection('pgsql');
        self::assertInstanceOf(Connection::class, $db);

        return $db;
    }
}

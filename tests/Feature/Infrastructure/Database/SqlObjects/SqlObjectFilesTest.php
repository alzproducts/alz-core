<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Database\SqlObjects;

use App\Infrastructure\Database\AgentRead\Listeners\RunAgentReadGrantsListener;
use App\Infrastructure\Database\SqlObjects\SqlObjectFolder;
use App\Infrastructure\Database\SqlObjects\SqlObjectTransaction;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Sleep;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(RunAgentReadGrantsListener::class)]
#[CoversClass(SqlObjectFolder::class)]
#[CoversClass(SqlObjectTransaction::class)]
#[Group('exclusive-database')]
final class SqlObjectFilesTest extends TestCase
{
    use DatabaseTransactions;
    use ReadsLiveSqlObjects;

    private const string READER = 'pgsql_reader';

    private const string LOCKED_VIEW = 'catalog.orders_view';

    /** @var list<string> */
    protected array $connectionsToTransact = ['pgsql'];

    #[Override]
    protected function tearDown(): void
    {
        DB::purge(self::READER);
        parent::tearDown();
    }

    #[Test]
    public function dropping_every_object_and_migrating_restores_them_exactly(): void
    {
        $before = $this->snapshot();
        $oids = $this->oids();
        $files = \array_keys(new SqlObjectFolder()->files());
        \sort($files);
        self::assertSame($files, \array_keys($oids));

        foreach ($this->liveObjects() as $object) {
            $this->db()->statement("DROP {$object->kind->value} {$object->identity}");
        }
        self::assertSame([], $this->liveObjects());

        $this->migrate();

        self::assertSame($before, $this->snapshot());
        self::assertSame([], \array_intersect($oids, $this->oids()));
    }

    #[Test]
    public function no_view_changes_when_a_table_it_reads_gains_a_column(): void
    {
        $before = $this->viewDefinitions();
        self::assertNotSame([], $before);

        foreach ($this->tables() as $table) {
            $this->db()->statement("ALTER TABLE {$table} ADD COLUMN zz_added_later integer");
        }
        $this->forgetEveryHash();

        $this->migrate();

        self::assertSame($before, $this->viewDefinitions());
    }

    #[Test]
    public function a_migrate_with_unchanged_files_recreates_nothing(): void
    {
        $this->migrate();
        $before = $this->oids();

        $this->migrate();

        self::assertSame($before, $this->oids());
    }

    #[Test]
    public function a_locked_view_is_retried_until_its_reader_finishes(): void
    {
        $before = $this->oids();
        $this->forgetEveryHash();
        Config::set('database.connections.' . self::READER, Config::array('database.connections.pgsql'));
        $reader = DB::connection(self::READER);
        $reader->beginTransaction();
        $reader->select('SELECT 1 FROM ' . self::LOCKED_VIEW . ' LIMIT 0');

        $started = \hrtime(true);
        $waits = [];
        Sleep::fake();
        Sleep::whenFakingSleep(static function () use ($reader, $started, &$waits): void {
            $waits[] = (\hrtime(true) - $started) / 1_000_000;
            $reader->rollBack();
        });

        $this->migrate();

        self::assertCount(1, $waits);
        // intentional: the 500 ms lock wait plus the unblocked statements before it.
        self::assertLessThan(1000, $waits[0]);
        self::assertSame([], \array_intersect($before, $this->oids()));
    }

    private function forgetEveryHash(): void
    {
        self::assertGreaterThan(0, $this->db()->table('utils.sql_object_versions')->update(['hash' => '']));
    }

    /** @return array<string, string> */
    private function viewDefinitions(): array
    {
        /** @var array<string, string> */
        return $this->db()->table('pg_views')
            ->whereIn('schemaname', SqlObjectFolder::SCHEMAS)
            ->orderByRaw('1')
            ->selectRaw("schemaname || '.' || viewname AS name, definition")
            ->pluck('definition', 'name')
            ->all();
    }

    /** @return list<string> */
    private function tables(): array
    {
        /** @var list<string> */
        return $this->db()->table('pg_tables')
            ->whereIn('schemaname', SqlObjectFolder::SCHEMAS)
            ->selectRaw("format('%I.%I', schemaname, tablename) AS name")
            ->pluck('name')
            ->all();
    }

    /** @return array<string, string> each covered object's definition, options, settings, comments, owner and access */
    private function snapshot(): array
    {
        $rows = $this->db()->select(
            <<<'SQL'
                SELECT c.oid::regclass::text AS name, jsonb_build_object(
                    'definition', pg_get_viewdef(c.oid),
                    'options', c.reloptions,
                    'owner', c.relowner::regrole::text,
                    'comment', obj_description(c.oid, 'pg_class'),
                    'access', (SELECT array_agg(a::text ORDER BY a::text) FROM aclexplode(c.relacl) a),
                    'columns', (
                        SELECT jsonb_agg(jsonb_build_array(
                            t.attname, format_type(t.atttypid, t.atttypmod), col_description(c.oid, t.attnum),
                            (SELECT array_agg(a::text ORDER BY a::text) FROM aclexplode(t.attacl) a)
                        ) ORDER BY t.attnum)
                        FROM pg_attribute t WHERE t.attrelid = c.oid AND t.attnum > 0
                    )
                )::text AS state
                FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
                WHERE c.relkind = 'v' AND n.nspname = ANY (string_to_array(?, ','))
                UNION ALL
                SELECT p.oid::regprocedure::text, jsonb_build_object(
                    'definition', pg_get_functiondef(p.oid),
                    'owner', p.proowner::regrole::text,
                    'comment', obj_description(p.oid, 'pg_proc'),
                    'access', (SELECT array_agg(a::text ORDER BY a::text) FROM aclexplode(p.proacl) a)
                )::text
                FROM pg_proc p JOIN pg_namespace n ON n.oid = p.pronamespace
                WHERE p.prokind = 'f' AND n.nspname = ANY (string_to_array(?, ','))
                ORDER BY 1
                SQL,
            \array_fill(0, 2, \implode(',', SqlObjectFolder::SCHEMAS)),
        );
        $snapshot = [];

        foreach ($rows as $row) {
            $snapshot[(string) $row->name] = (string) $row->state;
        }

        return $snapshot;
    }
}

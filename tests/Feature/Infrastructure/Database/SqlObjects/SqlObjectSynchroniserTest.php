<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Database\SqlObjects;

use App\Infrastructure\Database\Exceptions\SqlObjectException;
use App\Infrastructure\Database\SqlObjects\LiveSqlObjects;
use App\Infrastructure\Database\SqlObjects\SqlObjectSynchroniser;
use App\Infrastructure\Database\SqlObjects\SqlObjectVersions;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\File;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(LiveSqlObjects::class)]
#[CoversClass(SqlObjectException::class)]
#[CoversClass(SqlObjectSynchroniser::class)]
#[CoversClass(SqlObjectVersions::class)]
#[Group('exclusive-database')]
final class SqlObjectSynchroniserTest extends TestCase
{
    use DatabaseTransactions;
    use ReadsLiveSqlObjects;

    private const string FIXTURE = __DIR__ . '/Fixtures/database';

    private const string BASE = 'catalog.t_base';

    private const string DEPENDENT = 'catalog.t_dependent';

    private const string COUNTER = 'catalog.t_counter';

    /** @var list<string> */
    protected array $connectionsToTransact = ['pgsql'];

    private string $folder;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->folder = \sys_get_temp_dir() . '/' . \uniqid('sql-objects-', true);
        File::copyDirectory(self::FIXTURE, $this->folder);
        $this->app->useDatabasePath($this->folder);
        $this->migrate();
    }

    #[Override]
    protected function tearDown(): void
    {
        File::deleteDirectory($this->folder);
        parent::tearDown();
    }

    #[Test]
    public function a_changed_file_recreates_its_object_and_its_dependents_only(): void
    {
        $before = $this->oids();
        self::assertSame([self::BASE, self::COUNTER, self::DEPENDENT], \array_keys($before));

        $this->editView(self::BASE, '1 AS id', '2 AS id');
        $this->migrate();

        self::assertSame([self::COUNTER => $before[self::COUNTER]], \array_intersect($before, $this->oids()));
        self::assertSame(2, $this->db()->table(self::DEPENDENT)->value('id'));
    }

    #[Test]
    public function a_column_can_be_removed_or_retyped_under_a_dependent_view(): void
    {
        self::assertSame(['id' => 'integer', 'label' => 'text'], $this->columns(self::BASE));

        $this->editView(self::BASE, "1 AS id, 'one'::text AS label", '1::bigint AS id');
        $this->editView(self::DEPENDENT, 'id, label', 'id');
        $this->migrate();

        self::assertSame(['id' => 'bigint'], $this->columns(self::BASE));
        self::assertSame(['id' => 'bigint'], $this->columns(self::DEPENDENT));
    }

    #[Test]
    public function a_function_with_new_arguments_leaves_no_old_overload(): void
    {
        $this->write('functions', self::COUNTER, 'CREATE FUNCTION catalog.t_counter(step bigint, start bigint) RETURNS bigint LANGUAGE sql AS $$ SELECT start + step $$;');
        $this->migrate();

        $identities = \array_column($this->liveObjects(), 'identity', 'name');
        self::assertSame('catalog.t_counter(bigint,bigint)', $identities[self::COUNTER]);
        self::assertCount(3, $this->liveObjects());
    }

    #[Test]
    public function a_broken_file_fails_the_migrate_and_changes_no_object(): void
    {
        $before = $this->oids();
        $this->editView(self::BASE, '1 AS id', '2 AS id');
        $this->write('views', self::DEPENDENT, 'CREATE VIEW catalog.t_dependent AS SELECT missing_column FROM catalog.t_base;');

        $this->assertMigrateFails('database/views/catalog.t_dependent.sql', 'missing_column');

        self::assertSame($before, $this->oids());
    }

    #[Test]
    public function a_deleted_file_drops_its_object(): void
    {
        File::delete("{$this->folder}/views/" . self::DEPENDENT . '.sql');
        $this->migrate();

        self::assertSame([self::BASE, self::COUNTER], \array_keys($this->oids()));
        self::assertSame(2, $this->db()->table('utils.sql_object_versions')->count());
    }

    #[Test]
    public function a_dependent_without_a_file_stops_the_drop(): void
    {
        $this->db()->statement('CREATE VIEW public.t_without_a_file AS SELECT id FROM catalog.t_base');
        $before = $this->oids();
        $this->editView(self::BASE, '1 AS id', '2 AS id');

        $this->assertMigrateFails('catalog.t_base', 't_without_a_file');

        self::assertSame(1, $this->db()->table('public.t_without_a_file')->value('id'));
        self::assertSame($before, $this->oids());
    }

    #[Test]
    public function an_object_a_migration_created_fails_the_migrate(): void
    {
        $this->db()->statement('CREATE VIEW shopwired.t_from_a_migration AS SELECT 1 AS id');

        $this->assertMigrateFails('shopwired.t_from_a_migration', 'database/views/shopwired.t_from_a_migration.sql');
    }

    #[Test]
    public function a_file_that_creates_another_object_fails_the_migrate(): void
    {
        $this->write('views', self::DEPENDENT, 'CREATE VIEW catalog.t_other AS SELECT id FROM catalog.t_base;');

        $this->assertMigrateFails('catalog.t_other', 'database/views/catalog.t_other.sql');
    }

    #[Test]
    public function a_file_that_creates_nothing_fails_the_migrate(): void
    {
        $this->write('views', self::DEPENDENT, 'SELECT 1;');

        $this->assertMigrateFails('database/views/catalog.t_dependent.sql');
    }

    #[Test]
    public function a_trigger_function_needs_no_file(): void
    {
        $this->db()->statement('CREATE FUNCTION catalog.t_trigger() RETURNS trigger LANGUAGE plpgsql AS $$ BEGIN RETURN NEW; END $$');
        $before = $this->oids();

        $this->migrate();

        self::assertSame($before, $this->oids());
    }

    private function assertMigrateFails(string ...$expected): void
    {
        try {
            $this->migrate();
        } catch (SqlObjectException $e) {
            foreach ($expected as $part) {
                self::assertStringContainsString($part, $e->getMessage());
            }

            return;
        }

        self::fail('The migrate succeeded.');
    }

    private function editView(string $name, string $from, string $to): void
    {
        $sql = File::get("{$this->folder}/views/{$name}.sql");
        self::assertStringContainsString($from, $sql);
        $this->write('views', $name, \str_replace($from, $to, $sql));
    }

    private function write(string $subfolder, string $name, string $sql): void
    {
        File::put("{$this->folder}/{$subfolder}/{$name}.sql", $sql);
    }

    /** @return array<string, string> */
    private function columns(string $view): array
    {
        /** @var array<string, string> */
        return $this->db()->table('information_schema.columns')
            ->whereRaw("table_schema || '.' || table_name = ?", [$view])
            ->orderBy('ordinal_position')
            ->pluck('data_type', 'column_name')
            ->all();
    }
}

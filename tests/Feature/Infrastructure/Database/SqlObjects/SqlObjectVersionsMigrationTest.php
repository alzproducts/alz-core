<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Database\SqlObjects;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversNothing]
#[Group('exclusive-database')]
final class SqlObjectVersionsMigrationTest extends TestCase
{
    use DatabaseTransactions;
    use ReadsLiveSqlObjects;

    private const string MIGRATION = 'migrations/2026_12_23_100000_create_utils_sql_object_versions_table.php';

    /** @var list<string> */
    protected array $connectionsToTransact = ['pgsql'];

    #[Test]
    public function a_fresh_build_starts_later_migrations_without_the_old_copies(): void
    {
        self::assertNotSame([], $this->oids());
        $this->db()->table('migrations')->update(['batch' => 1]);

        $this->rerunTheMigration();

        self::assertSame([], $this->oids());
        self::assertSame(0, $this->db()->table('utils.sql_object_versions')->count());
    }

    #[Test]
    public function an_existing_database_keeps_its_objects_until_the_step_runs(): void
    {
        $before = $this->oids();
        $this->db()->table('migrations')->update(['batch' => 1]);
        $this->db()->table('migrations')->orderByDesc('id')->limit(1)->update(['batch' => 2]);

        $this->rerunTheMigration();

        self::assertSame($before, $this->oids());

        $this->migrate();

        self::assertSame(\array_keys($before), \array_keys($this->oids()));
        self::assertSame([], \array_intersect($before, $this->oids()));
    }

    private function rerunTheMigration(): void
    {
        /** @var Migration&object{up: callable, down: callable} $migration */
        $migration = require \database_path(self::MIGRATION);
        $migration->down();
        $migration->up();
    }
}

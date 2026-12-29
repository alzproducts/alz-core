<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Database\SqlObjects;

use App\Infrastructure\Database\Exceptions\SqlObjectException;
use App\Infrastructure\Database\SqlObjects\DependencyOrder;
use App\Infrastructure\Database\SqlObjects\SqlObjectFile;
use App\Infrastructure\Database\SqlObjects\SqlObjectFolder;
use App\Infrastructure\Database\SqlObjects\SqlObjectKind;
use App\Infrastructure\Database\SqlObjects\SqlObjectSource;
use Illuminate\Support\Facades\File;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(DependencyOrder::class)]
#[CoversClass(SqlObjectException::class)]
#[CoversClass(SqlObjectFile::class)]
#[CoversClass(SqlObjectFolder::class)]
#[CoversClass(SqlObjectKind::class)]
#[CoversClass(SqlObjectSource::class)]
final class SqlObjectFolderTest extends TestCase
{
    private string $folder;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->folder = \sys_get_temp_dir() . '/' . \uniqid('sql-object-folder-', true);
        File::makeDirectory("{$this->folder}/views", 0o755, true);
        File::makeDirectory("{$this->folder}/functions");
        $this->app->useDatabasePath($this->folder);
    }

    #[Override]
    protected function tearDown(): void
    {
        File::deleteDirectory($this->folder);
        parent::tearDown();
    }

    #[Test]
    public function a_files_values_replace_their_names(): void
    {
        $this->write('views/catalog.a.sql', "-- value RATE = 0.20\n-- value TYPES = 'x', 'y'\nCREATE VIEW catalog.a AS SELECT {RATE} WHERE 'x' IN ({TYPES}) AND '1' ~ '^\\d{1,3}$';");

        self::assertStringEndsWith("SELECT 0.20 WHERE 'x' IN ('x', 'y') AND '1' ~ '^\\d{1,3}$';", new SqlObjectFolder()->files()['catalog.a']->sql);
    }

    #[Test]
    public function a_file_with_an_undeclared_value_name_is_refused(): void
    {
        $this->write('views/catalog.a.sql', "-- value RATE = 0.20\nCREATE VIEW catalog.a AS SELECT {RATE}, {OTHER_RATE};");

        $this->assertRefused('database/views/catalog.a.sql: {OTHER_RATE}');
    }

    #[Test]
    public function each_file_follows_the_files_it_reads(): void
    {
        $this->write('views/catalog.a.sql', "CREATE VIEW catalog.a AS SELECT id FROM catalog.b(1);\nCOMMENT ON VIEW catalog.a IS 'x';");
        $this->write('functions/catalog.b.sql', 'CREATE FUNCTION catalog.b(n int) RETURNS TABLE (id int) LANGUAGE sql AS $$ SELECT id FROM catalog.c $$;');
        $this->write('views/catalog.c.sql', "-- not catalog.a's\nCREATE VIEW catalog.c AS SELECT 1 AS id;\nCOMMENT ON VIEW catalog.c IS 'It''s what catalog.b reads';");

        self::assertSame(['catalog.c', 'catalog.b', 'catalog.a'], \array_keys(new SqlObjectFolder()->files()));
    }

    #[Test]
    public function a_files_hash_covers_the_files_it_reads(): void
    {
        $this->write('views/catalog.a.sql', 'CREATE VIEW catalog.a AS SELECT id FROM catalog.b;');
        $this->write('views/catalog.b.sql', 'CREATE VIEW catalog.b AS SELECT id FROM catalog.c;');
        $this->write('views/catalog.c.sql', 'CREATE VIEW catalog.c AS SELECT 1 AS id;');
        $this->write('views/catalog.d.sql', 'CREATE VIEW catalog.d AS SELECT 1 AS id;');
        $before = $this->hashes();

        $this->write('views/catalog.c.sql', 'CREATE VIEW catalog.c AS SELECT 2 AS id;');

        self::assertSame(['catalog.d'], \array_keys(\array_intersect($before, $this->hashes())));
    }

    #[Test]
    public function files_that_read_each_other_are_refused(): void
    {
        $this->write('views/catalog.a.sql', 'CREATE VIEW catalog.a AS SELECT id FROM catalog.b;');
        $this->write('views/catalog.b.sql', 'CREATE VIEW catalog.b AS SELECT id FROM catalog.a;');

        $this->assertRefused('cycle: catalog.a, catalog.b');
    }

    #[Test]
    public function a_file_outside_the_covered_schemas_is_refused(): void
    {
        $this->write('views/access.a.sql', 'CREATE VIEW access.a AS SELECT 1 AS id;');

        $this->assertRefused('database/views/access.a.sql: name the file');
    }

    #[Test]
    public function a_view_and_a_function_of_one_name_are_refused(): void
    {
        $this->write('views/catalog.a.sql', 'CREATE VIEW catalog.a AS SELECT 1 AS id;');
        $this->write('functions/catalog.a.sql', 'CREATE FUNCTION catalog.a() RETURNS int LANGUAGE sql AS $$ SELECT 1 $$;');

        $this->assertRefused('already defines that name');
    }

    private function assertRefused(string $message): void
    {
        $this->expectException(SqlObjectException::class);
        $this->expectExceptionMessage($message);

        new SqlObjectFolder()->files();
    }

    private function write(string $path, string $sql): void
    {
        File::put("{$this->folder}/{$path}", $sql);
    }

    /** @return array<string, string> */
    private function hashes(): array
    {
        return \array_map(static fn(SqlObjectFile $file): string => $file->hash, new SqlObjectFolder()->files());
    }
}

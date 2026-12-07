<?php

declare(strict_types=1);

namespace Tests\Unit\Static;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\Unit\Static\Support\MigrationFileNameCheck;
use Tests\Unit\Static\Support\TrackedFiles;

#[CoversNothing]
#[Group('repo-static')]
final class MigrationFileNameTest extends TestCase
{
    #[Test]
    public function every_migration_follows_the_naming_pattern(): void
    {
        $paths = TrackedFiles::list(\base_path(), MigrationFileNameCheck::DIRECTORY);

        $this->assertSame([], MigrationFileNameCheck::violations($paths));
    }

    #[Test]
    public function misnamed_migrations_fail_with_the_fix(): void
    {
        $directory = MigrationFileNameCheck::DIRECTORY;

        $this->assertSame(
            [
                "{$directory}/2026_12_05_120000_create_catalog_things.PHP does not match the migration naming; " . MigrationFileNameCheck::FIX,
                "{$directory}/2026_12_05_12000_create_catalog_things_table.php does not match the migration naming; " . MigrationFileNameCheck::FIX,
                "{$directory}/2026_12_05_120000_Create_catalog_things_table.php does not match the migration naming; " . MigrationFileNameCheck::FIX,
                "{$directory}/2026_12_05_120000_catalog_things_table.php does not match the migration naming; " . MigrationFileNameCheck::FIX,
                "{$directory}/2026_12_08_120000_create_things_table_catalog.php does not match the migration naming; " . MigrationFileNameCheck::FIX,
            ],
            MigrationFileNameCheck::violations([
                "{$directory}/2026_12_05_120000_create_catalog_things_table.php",
                "{$directory}/2026_12_05_120000_create_catalog_things.PHP",
                "{$directory}/2026_12_05_12000_create_catalog_things_table.php",
                "{$directory}/2026_12_05_120000_Create_catalog_things_table.php",
                "{$directory}/2026_12_05_120000_catalog_things_table.php",
                "{$directory}/2026_12_08_120000_create_things_table_catalog.php",
                "{$directory}/2026_12_08_120000_create_catalog_things_table.php",
                "{$directory}/2026_12_05_120000_create_things_table_catalog.php",
                "{$directory}/" . MigrationFileNameCheck::NONCONFORMING[0],
            ]),
        );
    }

    #[Test]
    public function an_empty_listing_fails_closed(): void
    {
        $this->assertSame(['the file listing is empty'], MigrationFileNameCheck::violations([]));
    }
}

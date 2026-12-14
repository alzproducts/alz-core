<?php

declare(strict_types=1);

namespace Tests\Unit\Static;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\Unit\Static\Support\MigrationFileNameCheck;
use Tests\Unit\Static\Support\MigrationSchemaGuardCheck;
use Tests\Unit\Static\Support\TrackedFiles;

#[CoversNothing]
#[Group('repo-static')]
final class MigrationSchemaGuardTest extends TestCase
{
    #[Test]
    public function every_migration_passes_the_schema_guards(): void
    {
        $contents = [];

        foreach (TrackedFiles::list(\base_path(), MigrationFileNameCheck::DIRECTORY) as $path) {
            $contents[$path] = (string) \file_get_contents(\base_path($path));
        }

        $this->assertSame([], MigrationSchemaGuardCheck::violations($contents));
    }

    #[Test]
    public function unqualified_tables_fail_with_the_fix(): void
    {
        $this->assertSame(
            [
                'm/create.php: ' . MigrationSchemaGuardCheck::TABLE_FIX,
                'm/alter.php: ' . MigrationSchemaGuardCheck::TABLE_FIX,
            ],
            MigrationSchemaGuardCheck::violations([
                'm/create.php' => "Schema::create('orders', static function (Blueprint \$table): void {});",
                'm/alter.php' => 'Schema::connection(\'pgsql\')->table("orders", static function (Blueprint $table): void {});',
                'm/qualified.php' => "Schema::create('shopwired.orders', static function (Blueprint \$table): void {});",
                'm/' . MigrationSchemaGuardCheck::UNQUALIFIED_TABLES[0] => "Schema::create('cache', static function (Blueprint \$table): void {});",
            ]),
        );
    }

    #[Test]
    public function unguarded_schema_statements_fail_with_the_fix(): void
    {
        $this->assertSame(
            [
                'm/create.php: ' . MigrationSchemaGuardCheck::CREATE_FIX,
                'm/drop.php: ' . MigrationSchemaGuardCheck::DROP_FIX,
            ],
            MigrationSchemaGuardCheck::violations([
                'm/create.php' => "DB::statement('CREATE SCHEMA reporting');",
                'm/guarded.php' => "if (! DB::selectOne('SELECT 1 FROM pg_namespace WHERE nspname = ?', ['reporting'])) { DB::statement('CREATE SCHEMA reporting'); }",
                'm/drop.php' => "DB::statement('DROP SCHEMA reporting CASCADE');",
                'm/revoked.php' => "DB::statement('REVOKE ALL ON SCHEMA reporting FROM anon'); DB::statement('DROP SCHEMA reporting CASCADE');",
            ]),
        );
    }

    #[Test]
    public function creating_realtime_objects_fails_with_the_fix(): void
    {
        $this->assertSame(
            [
                'm/table.php: ' . MigrationSchemaGuardCheck::REALTIME_FIX,
                'm/function.php: ' . MigrationSchemaGuardCheck::REALTIME_FIX,
                'm/blueprint.php: ' . MigrationSchemaGuardCheck::REALTIME_FIX,
            ],
            MigrationSchemaGuardCheck::violations([
                'm/table.php' => "DB::statement('CREATE TABLE IF NOT EXISTS realtime.messages (id bigint)');",
                'm/function.php' => "DB::statement('CREATE OR REPLACE FUNCTION realtime.send(payload jsonb) RETURNS void AS \$\$ \$\$ LANGUAGE sql');",
                'm/blueprint.php' => "Schema::create('realtime.messages', static function (Blueprint \$table): void {});",
                'm/policy.php' => "DB::statement('CREATE POLICY staff_select ON realtime.messages FOR SELECT USING (true)');",
                'm/call.php' => "DB::statement('CREATE FUNCTION quickbooks.ping() RETURNS trigger AS \$\$ BEGIN PERFORM realtime.send(); END \$\$ LANGUAGE plpgsql');",
            ]),
        );
    }

    #[Test]
    public function an_empty_listing_fails_closed(): void
    {
        $this->assertSame(['the file listing is empty'], MigrationSchemaGuardCheck::violations([]));
    }
}

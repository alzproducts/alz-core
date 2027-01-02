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
    public function an_index_that_blocks_writes_to_an_existing_table_fails_with_the_fix(): void
    {
        $this->assertSame(
            [
                'm/sql.php: shopwired.orders: ' . MigrationSchemaGuardCheck::INDEX_FIX,
                'm/materialized_view.php: catalog.sales: ' . MigrationSchemaGuardCheck::INDEX_FIX,
                'm/blueprint.php: shopwired.orders: ' . MigrationSchemaGuardCheck::INDEX_FIX,
                'm/column.php: shopwired.orders: ' . MigrationSchemaGuardCheck::INDEX_FIX,
                'm/primary.php: shopwired.orders: ' . MigrationSchemaGuardCheck::INDEX_FIX,
                'm/unique.php: shopwired.orders: ' . MigrationSchemaGuardCheck::INDEX_FIX,
                'm/helper.php: shopwired.orders: ' . MigrationSchemaGuardCheck::INDEX_FIX,
                'm/loop.php: unknown_value: ' . MigrationSchemaGuardCheck::INDEX_FIX,
            ],
            MigrationSchemaGuardCheck::violations([
                'm/sql.php' => self::migration("DB::statement('CREATE INDEX orders_ref ON shopwired.orders (reference)');"),
                'm/materialized_view.php' => self::migration("DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS sales_sku ON catalog.sales (sku)');"),
                'm/blueprint.php' => self::migration("Schema::table('shopwired.orders', static function (Blueprint \$table): void { \$table->index('reference'); });"),
                // Laravel ignores online() here: it is set on the column, not on the index.
                'm/column.php' => self::migration("Schema::table('shopwired.orders', static function (Blueprint \$table): void { \$table->text('code')->unique()->online(); });"),
                // Laravel ignores online() on a primary key.
                'm/primary.php' => self::migration("Schema::table('shopwired.orders', static function (Blueprint \$table): void { \$table->primary('id')->online(); });"),
                'm/unique.php' => self::migration("DB::statement('ALTER TABLE shopwired.orders ADD COLUMN code text, ADD CONSTRAINT orders_code UNIQUE (code, site)');"),
                'm/helper.php' => self::migration('$this->addIndex();', "private const string TABLE = 'shopwired.orders'; private function addIndex(): void { DB::statement(sprintf('CREATE INDEX orders_ref ON %s (reference)', self::TABLE)); }"),
                'm/loop.php' => self::migration('foreach ($tables as $table) { DB::statement("CREATE INDEX ON {$table} (reference)"); }'),
            ]),
        );
    }

    #[Test]
    public function an_index_that_blocks_nothing_passes(): void
    {
        $this->assertSame([], MigrationSchemaGuardCheck::violations([
            'm/concurrent.php' => self::migration("DB::statement('CREATE INDEX CONCURRENTLY IF NOT EXISTS orders_ref ON shopwired.orders (reference)');"),
            'm/online.php' => self::migration("Schema::table('shopwired.orders', static function (Blueprint \$table): void { \$table->index('reference')->online(); });"),
            'm/using_index.php' => self::migration("DB::statement('ALTER TABLE shopwired.orders ADD CONSTRAINT orders_ref UNIQUE USING INDEX orders_ref');"),
            'm/new_table.php' => self::migration("Schema::create('shopwired.labels', static function (Blueprint \$table): void { \$table->id(); }); DB::statement('CREATE INDEX labels_name ON shopwired.labels (name)');"),
            'm/new_view.php' => self::migration("DB::statement('CREATE MATERIALIZED VIEW catalog.sales AS SELECT 1 AS id'); DB::statement('CREATE UNIQUE INDEX sales_id ON catalog.sales (id)');"),
            'm/down.php' => self::migration("DB::statement('DROP INDEX shopwired.orders_ref');", "public function down(): void { DB::statement('CREATE INDEX orders_ref ON shopwired.orders (reference)'); }"),
            'm/' . MigrationSchemaGuardCheck::BLOCKING_CHANGES['already run in production, and a merged migration is never edited'][0] => self::migration("DB::statement('CREATE INDEX orders_ref ON shopwired.orders (reference)');"),
        ]));
    }

    #[Test]
    public function a_constraint_checked_against_an_existing_table_fails_with_the_fix(): void
    {
        $this->assertSame(
            [
                'm/check.php: shopwired.orders: ' . MigrationSchemaGuardCheck::CONSTRAINT_FIX,
                'm/foreign_key.php: shopwired.orders: ' . MigrationSchemaGuardCheck::CONSTRAINT_FIX,
                'm/one_of_two.php: shopwired.orders: ' . MigrationSchemaGuardCheck::CONSTRAINT_FIX,
                'm/column.php: shopwired.orders: ' . MigrationSchemaGuardCheck::CONSTRAINT_FIX,
                'm/blueprint.php: shopwired.orders: ' . MigrationSchemaGuardCheck::CONSTRAINT_FIX,
                'm/constrained.php: shopwired.orders: ' . MigrationSchemaGuardCheck::CONSTRAINT_FIX,
                'm/references.php: shopwired.orders: ' . MigrationSchemaGuardCheck::CONSTRAINT_FIX,
                'm/validated_too_soon.php: shopwired.orders: ' . MigrationSchemaGuardCheck::CONSTRAINT_FIX,
            ],
            MigrationSchemaGuardCheck::violations([
                'm/check.php' => self::migration("DB::statement('ALTER TABLE shopwired.orders DROP CONSTRAINT total, ADD CONSTRAINT total CHECK (total > 0)');"),
                'm/foreign_key.php' => self::migration("DB::statement('ALTER TABLE ONLY shopwired.orders ADD FOREIGN KEY (customer_id) REFERENCES shopwired.customers (id)');"),
                'm/one_of_two.php' => self::migration("DB::statement('ALTER TABLE shopwired.orders ADD CONSTRAINT a CHECK (least(x, y) > 0), ADD CONSTRAINT b CHECK (z > 0) NOT VALID');"),
                'm/column.php' => self::migration("DB::statement('ALTER TABLE shopwired.orders ADD COLUMN customer_id bigint REFERENCES shopwired.customers (id)');"),
                'm/blueprint.php' => self::migration("Schema::table('shopwired.orders', static function (Blueprint \$table): void { \$table->foreign('customer_id')->references('id')->on('shopwired.customers'); });"),
                'm/constrained.php' => self::migration("Schema::table('shopwired.orders', static function (Blueprint \$table): void { \$table->foreignId('customer_id')->constrained('shopwired.customers'); });"),
                'm/references.php' => self::migration("Schema::table('shopwired.orders', static function (Blueprint \$table): void { \$table->foreignId('customer_id')->nullable()->references('id')->on('shopwired.customers'); });"),
                'm/validated_too_soon.php' => self::migration("DB::statement('ALTER TABLE shopwired.orders ADD CONSTRAINT total CHECK (total > 0) NOT VALID'); DB::statement('ALTER TABLE shopwired.orders VALIDATE CONSTRAINT total');"),
            ]),
        );
    }

    #[Test]
    public function a_constraint_that_checks_no_existing_rows_passes(): void
    {
        $this->assertSame([], MigrationSchemaGuardCheck::violations([
            'm/not_valid.php' => self::migration("DB::statement('ALTER TABLE shopwired.orders ADD CONSTRAINT a CHECK (least(x, y) > 0) NOT VALID, ADD CONSTRAINT b FOREIGN KEY (c) REFERENCES shopwired.customers (id) ON DELETE CASCADE NOT VALID');"),
            'm/blueprint.php' => self::migration("Schema::table('shopwired.orders', static function (Blueprint \$table): void { \$table->foreign('customer_id')->references('id')->on('shopwired.customers')->notValid(); });"),
            'm/new_table.php' => self::migration("DB::statement('CREATE TABLE IF NOT EXISTS shopwired.labels (id bigint)'); DB::statement('ALTER TABLE shopwired.labels ADD CONSTRAINT positive CHECK (id > 0)');"),
            'm/later_step.php' => self::migration("DB::statement('ALTER TABLE shopwired.orders VALIDATE CONSTRAINT total');"),
        ]));
    }

    #[Test]
    public function an_empty_listing_fails_closed(): void
    {
        $this->assertSame(['the file listing is empty'], MigrationSchemaGuardCheck::violations([]));
    }

    private static function migration(string $up, string $members = ''): string
    {
        return "<?php return new class extends Migration { public function up(): void { {$up} } {$members} };";
    }
}

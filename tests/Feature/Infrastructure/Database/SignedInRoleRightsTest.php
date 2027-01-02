<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Database;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Infrastructure\Database\SqlObjects\ReadsLiveSqlObjects;
use Tests\TestCase;

#[CoversNothing]
#[Group('exclusive-database')]
final class SignedInRoleRightsTest extends TestCase
{
    use DatabaseTransactions;
    use ReadsLiveSqlObjects;

    private const string MIGRATION = 'database/migrations/2027_01_02_100000_harden_catalog_and_other_schemas_authenticated_grants.php';

    private const string ROLE = 'authenticated';

    private const array AFFECTED_SCHEMAS = [
        'catalog',
        'checkout',
        'customer_service',
        'linnworks',
        'marketing',
        'operations',
        'public_ingest',
        'reviews_io',
        'shopwired',
    ];

    private const string INSUFFICIENT_PRIVILEGE = '42501';

    /** @var list<string> */
    protected array $connectionsToTransact = ['pgsql'];

    /** @return array<string, array{string}> */
    public static function affectedSchemas(): array
    {
        $schemas = [];
        foreach (self::AFFECTED_SCHEMAS as $schema) {
            $schemas[$schema] = [$schema];
        }

        return $schemas;
    }

    #[Test]
    #[DataProvider('affectedSchemas')]
    public function the_role_holds_no_privilege_on_any_relation(string $schema): void
    {
        self::assertNotSame([], $this->relations($schema));
        self::assertSame([], $this->relationsTheRoleCanUse($schema));
    }

    #[Test]
    #[DataProvider('affectedSchemas')]
    public function the_role_holds_no_usage_on_the_schema(string $schema): void
    {
        self::assertFalse($this->db()->scalar('SELECT has_schema_privilege(?, ?, ?)', [self::ROLE, $schema, 'USAGE, CREATE']));
    }

    #[Test]
    #[DataProvider('affectedSchemas')]
    public function a_query_as_the_role_is_refused_on_every_table(string $schema): void
    {
        $tables = $this->relations($schema, 'rp');
        self::assertNotSame([], $tables);
        self::assertFalse($this->refusesTheRole('config.dashboard'));

        self::assertSame($tables, \array_values(\array_filter($tables, $this->refusesTheRole(...))));
    }

    #[Test]
    #[DataProvider('affectedSchemas')]
    public function a_new_table_gives_the_role_no_rights(string $schema): void
    {
        $this->db()->statement("CREATE TABLE {$schema}.cor638_new (id serial PRIMARY KEY)");

        self::assertContains("{$schema}.cor638_new", $this->relations($schema));
        self::assertContains("{$schema}.cor638_new_id_seq", $this->relations($schema));
        self::assertSame([], $this->relationsTheRoleCanUse($schema));
    }

    #[Test]
    public function applying_every_view_and_function_file_again_gives_the_role_no_rights(): void
    {
        $before = $this->oids();
        $this->db()->table('utils.sql_object_versions')->update(['hash' => '']);

        $this->migrate();

        self::assertSame(\array_keys($before), \array_keys($this->oids()));
        self::assertSame([], \array_intersect($before, $this->oids()));
        self::assertSame([], $this->rights(self::ROLE, self::AFFECTED_SCHEMAS));
        self::assertSame([], $this->functionsTheRoleCanCall());
    }

    #[Test]
    public function the_migration_removes_the_former_rights_and_keeps_the_roles_rights_elsewhere(): void
    {
        $this->grantFormerRights();
        $elsewhere = $this->schemasElsewhere();
        $before = $this->rights(self::ROLE, $elsewhere);
        self::assertNotSame([], $this->rights(self::ROLE, self::AFFECTED_SCHEMAS));
        foreach (['access', 'config', 'public', 'utils'] as $schema) {
            self::assertContains("schema {$schema} USAGE", $before);
        }

        self::runMigration();

        self::assertSame([], $this->rights(self::ROLE, self::AFFECTED_SCHEMAS));
        self::assertSame($before, $this->rights(self::ROLE, $elsewhere));
    }

    #[Test]
    public function the_migration_keeps_every_service_role_right(): void
    {
        $this->grantFormerRights();
        $schemas = [...self::AFFECTED_SCHEMAS, ...$this->schemasElsewhere()];
        $before = $this->rights('service_role', $schemas);
        foreach (self::AFFECTED_SCHEMAS as $schema) {
            self::assertContains("schema {$schema} USAGE", $before);
        }

        self::runMigration();

        self::assertSame($before, $this->rights('service_role', $schemas));
    }

    private static function runMigration(): void
    {
        $migration = require \base_path(self::MIGRATION);
        self::assertInstanceOf(Migration::class, $migration);
        self::assertTrue(\method_exists($migration, 'up'));
        $migration->up();
    }

    /** Puts back what the schema migrations and the view and function files granted the role before this change. */
    private function grantFormerRights(): void
    {
        foreach (self::AFFECTED_SCHEMAS as $schema) {
            foreach ([
                "GRANT USAGE ON SCHEMA {$schema} TO authenticated",
                "GRANT SELECT, INSERT, UPDATE, DELETE ON ALL TABLES IN SCHEMA {$schema} TO authenticated",
                "GRANT USAGE, SELECT ON ALL SEQUENCES IN SCHEMA {$schema} TO authenticated",
                "GRANT EXECUTE ON ALL FUNCTIONS IN SCHEMA {$schema} TO authenticated",
                "ALTER DEFAULT PRIVILEGES IN SCHEMA {$schema} GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO authenticated",
                "ALTER DEFAULT PRIVILEGES IN SCHEMA {$schema} GRANT USAGE, SELECT ON SEQUENCES TO authenticated",
            ] as $grant) {
                $this->db()->statement($grant);
            }
        }
    }

    private function refusesTheRole(string $table): bool
    {
        try {
            $this->db()->transaction(function () use ($table): void {
                $this->db()->statement('SET LOCAL ROLE ' . self::ROLE);
                $this->db()->select("SELECT 1 FROM {$table} LIMIT 1");
                $this->db()->statement('RESET ROLE');
            });
        } catch (QueryException $error) {
            self::assertSame(self::INSUFFICIENT_PRIVILEGE, $error->getCode());

            return true;
        }

        return false;
    }

    /** @return list<string> */
    private function relations(string $schema, string $kinds = 'rpvmfS'): array
    {
        /** @var list<string> */
        return \array_column($this->db()->select(
            "SELECT format('%I.%I', n.nspname, c.relname) AS name
             FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
             WHERE n.nspname = ? AND c.relkind::text = ANY (string_to_array(?, NULL))
             ORDER BY 1",
            [$schema, $kinds],
        ), 'name');
    }

    /** @return list<string> the relations the role has any privilege on, its own or through PUBLIC */
    private function relationsTheRoleCanUse(string $schema): array
    {
        return \array_values(\array_filter($this->relations($schema), fn(string $relation): bool => (bool) $this->db()->scalar(
            "SELECT CASE WHEN c.relkind = 'S'
                 THEN has_sequence_privilege(r.role, c.oid, 'USAGE, SELECT, UPDATE')
                 ELSE has_table_privilege(r.role, c.oid, 'SELECT, INSERT, UPDATE, DELETE, TRUNCATE, REFERENCES, TRIGGER, MAINTAIN')
                     OR has_any_column_privilege(r.role, c.oid, 'SELECT, INSERT, UPDATE, REFERENCES')
             END
             FROM pg_class c, (SELECT ?::name AS role) r WHERE c.oid = ?::regclass",
            [self::ROLE, $relation],
        )));
    }

    /** @return list<string> the functions of the affected schemas the role may execute, itself or through PUBLIC */
    private function functionsTheRoleCanCall(): array
    {
        /** @var list<string> */
        return \array_column($this->db()->select(
            "SELECT p.oid::regprocedure::text AS name
             FROM pg_proc p JOIN pg_namespace n ON n.oid = p.pronamespace
             WHERE n.nspname = ANY (string_to_array(?, ',')) AND has_function_privilege(?::name, p.oid, 'EXECUTE')
             ORDER BY 1",
            [\implode(',', self::AFFECTED_SCHEMAS), self::ROLE],
        ), 'name');
    }

    /** @return list<string> */
    private function schemasElsewhere(): array
    {
        /** @var list<string> */
        return $this->db()->table('pg_namespace')
            ->whereNotIn('nspname', self::AFFECTED_SCHEMAS)
            ->orderBy('nspname')
            ->pluck('nspname')
            ->all();
    }

    /**
     * @param list<string> $schemas
     *
     * @return list<string> each right granted to the role itself: on a schema, relation, column or function, or by default
     */
    private function rights(string $role, array $schemas): array
    {
        /** @var list<string> */
        return \array_column($this->db()->select(
            <<<'SQL'
                SELECT o.object || ' ' || a.privilege_type AS granted
                FROM (
                    SELECT n.nspname, 'schema ' || n.nspname AS object, n.nspacl AS acl FROM pg_namespace n
                    UNION ALL
                    SELECT n.nspname, 'relation ' || c.oid::regclass, c.relacl
                    FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
                    UNION ALL
                    SELECT n.nspname, 'column ' || c.oid::regclass || '.' || t.attname, t.attacl
                    FROM pg_attribute t JOIN pg_class c ON c.oid = t.attrelid JOIN pg_namespace n ON n.oid = c.relnamespace
                    UNION ALL
                    SELECT n.nspname, 'function ' || p.oid::regprocedure, p.proacl
                    FROM pg_proc p JOIN pg_namespace n ON n.oid = p.pronamespace
                    UNION ALL
                    SELECT n.nspname, 'default ' || n.nspname || ' ' || d.defaclobjtype::text || ' by ' || d.defaclrole::regrole, d.defaclacl
                    FROM pg_default_acl d JOIN pg_namespace n ON n.oid = d.defaclnamespace
                ) o, aclexplode(o.acl) a
                WHERE a.grantee = ?::regrole AND o.nspname = ANY (string_to_array(?, ','))
                ORDER BY 1
                SQL,
            [$role, \implode(',', $schemas)],
        ), 'granted');
    }
}

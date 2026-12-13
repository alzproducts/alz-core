<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Access;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversNothing]
final class AdoptedTablesAnonGrantsTest extends TestCase
{
    private const array ADOPTED_TABLES = [
        'access.department_permissions',
        'access.departments',
        'access.permissions',
        'access.role_permissions',
        'access.roles',
        'access.user_departments',
        'access.user_permissions',
        'access.user_roles',
        'public.auth_allowed_domains',
        'public.auth_allowed_emails',
        'public.profiles',
        'public.system_cache',
        'public.user_api_keys',
    ];

    private const array TABLE_PRIVILEGES = [
        'SELECT', 'INSERT', 'UPDATE', 'DELETE', 'TRUNCATE', 'REFERENCES', 'TRIGGER', 'MAINTAIN',
    ];

    private const array KEPT_GRANTEES = ['authenticated', 'service_role'];

    #[Test]
    public function anon_holds_no_privilege_on_the_adopted_tables(): void
    {
        self::assertTrue(self::roleExists('anon'), 'The Supabase anon role is missing');

        $granted = [];
        foreach (self::ADOPTED_TABLES as $table) {
            foreach (self::TABLE_PRIVILEGES as $privilege) {
                if (self::hasTablePrivilege('anon', $table, $privilege)) {
                    $granted[] = "anon {$privilege} ON {$table}";
                }
            }
        }

        self::assertSame([], $granted);
    }

    #[Test]
    public function authenticated_and_service_role_keep_their_adopted_table_grants(): void
    {
        $missing = [];
        foreach (self::KEPT_GRANTEES as $role) {
            foreach (self::ADOPTED_TABLES as $table) {
                foreach (['SELECT', 'INSERT', 'UPDATE', 'DELETE'] as $privilege) {
                    if (!self::hasTablePrivilege($role, $table, $privilege)) {
                        $missing[] = "{$role} {$privilege} ON {$table}";
                    }
                }
            }
        }

        self::assertSame([], $missing);
    }

    private static function roleExists(string $role): bool
    {
        return DB::selectOne('SELECT 1 AS found FROM pg_roles WHERE rolname = ?', [$role]) !== null;
    }

    private static function hasTablePrivilege(string $role, string $table, string $privilege): bool
    {
        $row = DB::selectOne('SELECT has_table_privilege(?, ?, ?) AS granted', [$role, $table, $privilege]);
        self::assertNotNull($row);

        return (bool) $row->granted;
    }
}

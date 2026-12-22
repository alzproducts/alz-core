<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Database\Access;

use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use stdClass;
use Tests\TestCase;

/**
 * Write policies on the access tables alz-admin reaches through PostgREST, run as the
 * `authenticated` role with Supabase JWT claims, as PostgREST runs them.
 */
#[CoversNothing]
final class AccessWritePoliciesTest extends TestCase
{
    use DatabaseTransactions;

    private const array TABLES = [
        'department_permissions',
        'departments',
        'permissions',
        'role_permissions',
        'user_departments',
        'user_permissions',
    ];

    /** Write policies (INSERT, UPDATE, DELETE, ALL) on TABLES. */
    private const int WRITE_POLICY_COUNT = 19;

    private int $departmentId;

    private int $otherDepartmentId;

    private int $permissionId;

    private int $roleId;

    private int $guestRoleId;

    private string $targetUserId;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $suffix = Str::lower(Str::random(10));
        $this->departmentId = $this->insertId('access.departments', ['name' => "policy-test-{$suffix}"]);
        $this->otherDepartmentId = $this->insertId('access.departments', ['name' => "policy-test-other-{$suffix}"]);
        $this->permissionId = $this->insertId('access.permissions', ['action' => 'view', 'resource' => "res-{$suffix}"]);
        $this->roleId = $this->roleIdNamed('standard');
        $this->guestRoleId = $this->roleIdNamed('guest');
        $this->targetUserId = $this->createUser('standard', approved: true);

        DB::table('access.department_permissions')->insert(['department_id' => $this->departmentId, 'permission_id' => $this->permissionId]);
        DB::table('access.role_permissions')->insert(['role_id' => $this->roleId, 'permission_id' => $this->permissionId]);
        DB::table('access.user_departments')->insert(['user_id' => $this->targetUserId, 'department_id' => $this->departmentId]);
        DB::table('access.user_permissions')->insert(['user_id' => $this->targetUserId, 'permission_id' => $this->permissionId]);
    }

    #[Test]
    public function no_write_policy_on_the_access_tables_checks_the_role_inline(): void
    {
        $inline = \array_filter($this->writePolicies(), static fn(stdClass $policy): bool => $policy->reads_role_tables);

        self::assertSame([], self::names($inline));
    }

    #[Test]
    public function every_write_policy_on_the_access_tables_calls_a_role_helper(): void
    {
        $policies = $this->writePolicies();
        self::assertCount(self::WRITE_POLICY_COUNT, $policies);

        $withoutHelper = \array_filter($policies, static fn(stdClass $policy): bool => !$policy->calls_role_helper);

        self::assertSame([], self::names($withoutHelper));
    }

    #[Test]
    public function an_unapproved_admin_cannot_insert_a_department(): void
    {
        $admin = $this->createUser('admin', approved: false);

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('row-level security policy');

        $this->asUser($admin, static fn(): bool => DB::table('access.departments')->insert(['id' => self::freshId(), 'name' => 'policy-test-unapproved-' . Str::random(8)]));
    }

    #[Test]
    public function an_approved_admin_can_insert_a_department(): void
    {
        $admin = $this->createUser('admin', approved: true);
        $name = 'policy-test-approved-' . Str::random(8);

        $this->asUser($admin, static fn(): bool => DB::table('access.departments')->insert(['id' => self::freshId(), 'name' => $name]));

        self::assertTrue(DB::table('access.departments')->where('name', $name)->exists());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function managerAllowedWrites(): iterable
    {
        yield 'update departments' => ['updateDepartment'];
        yield 'update department_permissions' => ['updateDepartmentPermission'];
        yield 'insert user_departments' => ['insertUserDepartment'];
        yield 'update user_departments' => ['updateUserDepartment'];
        yield 'delete user_departments' => ['deleteUserDepartment'];
    }

    #[Test]
    #[DataProvider('managerAllowedWrites')]
    public function an_approved_manager_keeps_each_write_the_policies_allow(string $write): void
    {
        $manager = $this->createUser('manager', approved: true);

        $affected = $this->asUser($manager, $this->write($write));

        self::assertSame(1, $affected);
    }

    #[Test]
    #[DataProvider('managerAllowedWrites')]
    public function an_unapproved_manager_loses_each_write_the_policies_allow_a_manager(string $write): void
    {
        $manager = $this->createUser('manager', approved: false);

        $this->assertRefused($manager, $write);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function managerForbiddenWrites(): iterable
    {
        yield 'insert departments' => ['insertDepartment'];
        yield 'delete departments' => ['deleteDepartment'];
        yield 'insert department_permissions' => ['insertDepartmentPermission'];
        yield 'delete department_permissions' => ['deleteDepartmentPermission'];
        yield 'insert permissions' => ['insertPermission'];
        yield 'update permissions' => ['updatePermission'];
        yield 'delete permissions' => ['deletePermission'];
        yield 'insert role_permissions' => ['insertRolePermission'];
        yield 'update role_permissions' => ['updateRolePermission'];
        yield 'delete role_permissions' => ['deleteRolePermission'];
        yield 'insert user_permissions' => ['insertUserPermission'];
        yield 'update user_permissions' => ['updateUserPermission'];
        yield 'delete user_permissions' => ['deleteUserPermission'];
    }

    #[Test]
    #[DataProvider('managerForbiddenWrites')]
    public function an_approved_manager_is_still_refused_each_write_the_policies_forbid(string $write): void
    {
        $manager = $this->createUser('manager', approved: true);

        $this->assertRefused($manager, $write);
    }

    /**
     * The manager-forbidden writes an admin may make: no policy allows an INSERT on permissions.
     *
     * @return iterable<string, array{string}>
     */
    public static function adminOnlyWrites(): iterable
    {
        foreach (self::managerForbiddenWrites() as $case => $write) {
            if ($write !== ['insertPermission']) {
                yield $case => $write;
            }
        }
    }

    /**
     * Positive control: each refused manager write reaches a row an approved admin can write.
     */
    #[Test]
    #[DataProvider('adminOnlyWrites')]
    public function an_approved_admin_can_make_each_write_forbidden_to_a_manager(string $write): void
    {
        $admin = $this->createUser('admin', approved: true);

        $affected = $this->asUser($admin, $this->write($write));

        self::assertSame(1, $affected);
    }

    /**
     * An INSERT that fails its WITH CHECK raises; an UPDATE or DELETE that its USING hides changes no row.
     */
    private function assertRefused(string $userId, string $write): void
    {
        try {
            $affected = $this->asUser($userId, $this->write($write));
        } catch (QueryException $e) {
            self::assertStringContainsString('row-level security policy', $e->getMessage());

            return;
        }

        self::assertSame(0, $affected);
    }

    /**
     * @return Closure(): int
     */
    private function write(string $write): Closure
    {
        $suffix = Str::lower(Str::random(8));
        $newUserId = $write === 'insertUserPermission' ? $this->createUser('standard', approved: true) : null;

        return match ($write) {
            'insertDepartment' => static fn(): int => (int) DB::table('access.departments')->insert(['id' => self::freshId(), 'name' => "policy-test-mgr-{$suffix}"]),
            'updateDepartment' => fn(): int => DB::table('access.departments')->where('id', $this->departmentId)->update(['description' => 'edited']),
            'deleteDepartment' => fn(): int => DB::table('access.departments')->where('id', $this->otherDepartmentId)->delete(),
            'insertDepartmentPermission' => fn(): int => (int) DB::table('access.department_permissions')->insert(['department_id' => $this->otherDepartmentId, 'permission_id' => $this->permissionId]),
            'updateDepartmentPermission' => fn(): int => DB::table('access.department_permissions')->where('department_id', $this->departmentId)->update(['updated_at' => \now()]),
            'deleteDepartmentPermission' => fn(): int => DB::table('access.department_permissions')->where('department_id', $this->departmentId)->delete(),
            'insertPermission' => static fn(): int => (int) DB::table('access.permissions')->insert(['id' => self::freshId(), 'action' => 'view', 'resource' => "res-{$suffix}"]),
            'updatePermission' => fn(): int => DB::table('access.permissions')->where('id', $this->permissionId)->update(['description' => 'edited']),
            'deletePermission' => fn(): int => DB::table('access.permissions')->where('id', $this->permissionId)->delete(),
            'insertRolePermission' => fn(): int => (int) DB::table('access.role_permissions')->insert(['role_id' => $this->guestRoleId, 'permission_id' => $this->permissionId]),
            'updateRolePermission' => fn(): int => DB::table('access.role_permissions')->where('role_id', $this->roleId)->where('permission_id', $this->permissionId)->update(['updated_at' => \now()]),
            'deleteRolePermission' => fn(): int => DB::table('access.role_permissions')->where('role_id', $this->roleId)->where('permission_id', $this->permissionId)->delete(),
            'insertUserDepartment' => fn(): int => (int) DB::table('access.user_departments')->insert(['user_id' => $this->targetUserId, 'department_id' => $this->otherDepartmentId]),
            'updateUserDepartment' => fn(): int => DB::table('access.user_departments')->where('user_id', $this->targetUserId)->update(['updated_at' => \now()]),
            'deleteUserDepartment' => fn(): int => DB::table('access.user_departments')->where('user_id', $this->targetUserId)->delete(),
            'insertUserPermission' => fn(): int => (int) DB::table('access.user_permissions')->insert(['user_id' => $newUserId, 'permission_id' => $this->permissionId]),
            'updateUserPermission' => fn(): int => DB::table('access.user_permissions')->where('user_id', $this->targetUserId)->update(['reason' => 'edited']),
            'deleteUserPermission' => fn(): int => DB::table('access.user_permissions')->where('user_id', $this->targetUserId)->delete(),
        };
    }

    /**
     * Every write policy on the six tables, with what its expressions reference, read from
     * pg_depend: the deparsed text in pg_policies drops schemas on the connection's search_path.
     *
     * @return list<stdClass>
     */
    private function writePolicies(): array
    {
        /** @var list<stdClass> $policies */
        $policies = DB::select(
            <<<'SQL'
                SELECT c.relname AS tablename, p.polname AS policyname,
                    EXISTS (
                        SELECT 1 FROM pg_depend d
                        WHERE d.classid = 'pg_policy'::regclass AND d.objid = p.oid
                            AND d.refclassid = 'pg_class'::regclass
                            AND d.refobjid IN ('access.user_roles'::regclass, 'access.roles'::regclass)
                    ) AS reads_role_tables,
                    EXISTS (
                        SELECT 1 FROM pg_depend d
                        WHERE d.classid = 'pg_policy'::regclass AND d.objid = p.oid
                            AND d.refclassid = 'pg_proc'::regclass
                            AND d.refobjid IN ('utils.is_admin(uuid)'::regprocedure, 'utils.is_admin_or_manager(uuid)'::regprocedure)
                    ) AS calls_role_helper
                FROM pg_policy p
                JOIN pg_class c ON c.oid = p.polrelid
                JOIN pg_namespace n ON n.oid = c.relnamespace
                WHERE n.nspname = 'access'
                    AND c.relname = ANY (CAST(? AS text[]))
                    AND p.polcmd <> 'r'
                ORDER BY c.relname, p.polname
            SQL,
            ['{' . \implode(',', self::TABLES) . '}'],
        );

        return $policies;
    }

    /**
     * @param array<array-key, stdClass> $policies
     *
     * @return list<string>
     */
    private static function names(array $policies): array
    {
        return \array_values(\array_map(static fn(stdClass $policy): string => "{$policy->tablename}: {$policy->policyname}", $policies));
    }

    /**
     * Runs the write as PostgREST would for the user: role `authenticated`, with their JWT claims.
     *
     * @template T
     *
     * @param Closure(): T $write
     *
     * @return T
     */
    private function asUser(string $userId, Closure $write): mixed
    {
        $claims = ['sub' => $userId, 'role' => 'authenticated', 'aal' => 'aal2'];

        DB::select("SELECT set_config('request.jwt.claims', ?, true)", [\json_encode($claims, JSON_THROW_ON_ERROR)]);
        DB::statement('SET LOCAL ROLE authenticated');

        try {
            return DB::transaction($write);
        } finally {
            DB::statement('RESET ROLE');
        }
    }

    private function createUser(string $role, bool $approved): string
    {
        $id = (string) Str::uuid();

        DB::table('auth.users')->insert([
            'id' => $id,
            'email' => "{$id}@example.test",
            'raw_user_meta_data' => \json_encode(['first_name' => 'Policy', 'last_name' => 'Test'], JSON_THROW_ON_ERROR),
        ]);
        // intentional: alz-admin's Supabase creates the profile on signup; the CI baseline has no such trigger.
        DB::table('public.profiles')->upsert(
            [['id' => $id, 'first_name' => 'Policy', 'last_name' => 'Test', 'is_approved' => $approved]],
            ['id'],
            ['is_approved'],
        );
        DB::table('access.user_roles')->insert(['user_id' => $id, 'role_id' => $this->roleIdNamed($role)]);

        return $id;
    }

    /**
     * Seeded by alz-admin's Supabase; the CI baseline starts with no roles.
     */
    private function roleIdNamed(string $name): int
    {
        DB::table('access.roles')->insertOrIgnore(['id' => self::freshId(), 'name' => $name]);
        $id = DB::table('access.roles')->where('name', $name)->value('id');
        self::assertIsInt($id);

        return $id;
    }

    /**
     * An id given explicitly, since `authenticated` holds no USAGE on the id sequences:
     * these tests cover the policies, not the sequence grants.
     */
    private static function freshId(): int
    {
        return \random_int(1_000_000_000, 2_000_000_000);
    }

    /**
     * @param array<string, mixed> $values
     */
    private function insertId(string $table, array $values): int
    {
        $id = DB::table($table)->insertGetId($values);
        self::assertIsInt($id);

        return $id;
    }
}

<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The adopted write policies on these six access tables joined access.user_roles and
 * access.roles inline, so revoking a user's approval (profiles.is_approved) left their
 * direct PostgREST writes open. The utils role helpers also require approval.
 * Each policy keeps its name, command and grantee; only its role check changes.
 */
return new class extends Migration {
    private const string ADMIN = 'utils.is_admin(auth.uid())';

    private const string ADMIN_OR_MANAGER = 'utils.is_admin_or_manager(auth.uid())';

    /** The tables whose reads by a write policy mean an inline role check. */
    private const array ROLE_TABLES = ['access.user_roles', 'access.roles'];

    /** pg_policy.polcmd for SELECT; every other command writes. */
    private const string SELECT_COMMAND = 'r';

    private const array TABLES = [
        'department_permissions',
        'departments',
        'permissions',
        'role_permissions',
        'user_departments',
        'user_permissions',
    ];

    /**
     * Policy name => [table, USING expression or null, WITH CHECK expression or null].
     * A manager-only policy moves to ADMIN_OR_MANAGER: each sits beside an admin policy
     * for the same command, so who may write is unchanged.
     */
    private const array POLICIES = [
        'Only non-system permissions can be deleted by admins' => ['permissions', self::ADMIN . ' AND is_system = false', null],
        'Permissions are modifiable by admins only' => ['permissions', self::ADMIN, null],
        'Departments are deletable by admins' => ['departments', self::ADMIN, null],
        'Departments are insertable by admins' => ['departments', null, self::ADMIN],
        'Departments are updatable by admins' => ['departments', self::ADMIN, null],
        'Departments are updatable by managers' => ['departments', self::ADMIN_OR_MANAGER, null],
        'User department assignments are deletable by admins or managers' => ['user_departments', self::ADMIN_OR_MANAGER, null],
        'User department assignments are insertable by admins or manager' => ['user_departments', null, self::ADMIN_OR_MANAGER],
        'User department assignments are updatable by admins or managers' => ['user_departments', self::ADMIN_OR_MANAGER, null],
        'User permissions are deletable by admins' => ['user_permissions', self::ADMIN, null],
        'User permissions are insertable by admins' => ['user_permissions', null, self::ADMIN],
        'User permissions are updatable by admins' => ['user_permissions', self::ADMIN, null],
        'Role permissions are creatable by admins only' => ['role_permissions', null, self::ADMIN],
        'Role permissions are deletable by admins only' => ['role_permissions', self::ADMIN, null],
        'Role permissions are modifiable by admins only' => ['role_permissions', self::ADMIN, self::ADMIN],
        'Department permissions are deletable by admins' => ['department_permissions', self::ADMIN, null],
        'Department permissions are insertable by admins' => ['department_permissions', null, self::ADMIN],
        'Department permissions are updatable by admins' => ['department_permissions', self::ADMIN, null],
        'Department permissions are updatable by managers' => ['department_permissions', self::ADMIN_OR_MANAGER, null],
    ];

    public function up(): void
    {
        foreach (self::POLICIES as $name => [$table, $using, $check]) {
            $clauses = ($using === null ? '' : " USING ({$using})") . ($check === null ? '' : " WITH CHECK ({$check})");
            DB::statement("ALTER POLICY \"{$name}\" ON access.{$table}{$clauses}");
        }

        $this->assertNoInlineRoleCheck();
    }

    public function down(): void
    {
        throw new LogicException('forward-only');
    }

    /**
     * Fails the migration when a write policy outside POLICIES (such as one added by hand
     * in production) still reads the role tables, rather than leaving it ungated. Reads
     * pg_depend, since pg_policies deparses without the schemas on the search_path.
     */
    private function assertNoInlineRoleCheck(): void
    {
        $inline = DB::select(<<<'SQL'
            SELECT c.relname AS tablename, p.polname AS policyname
            FROM pg_policy p
            JOIN pg_class c ON c.oid = p.polrelid
            JOIN pg_namespace n ON n.oid = c.relnamespace
            WHERE n.nspname = 'access'
                AND c.relname = ANY (CAST(? AS text[]))
                AND p.polcmd <> ?
                AND EXISTS (
                    SELECT 1 FROM pg_depend d
                    WHERE d.classid = 'pg_policy'::regclass AND d.objid = p.oid
                        AND d.refclassid = 'pg_class'::regclass
                        AND d.refobjid = ANY (CAST(? AS regclass[]))
                )
        SQL, ['{' . implode(',', self::TABLES) . '}', self::SELECT_COMMAND, '{' . implode(',', self::ROLE_TABLES) . '}']);

        if ($inline !== []) {
            throw new RuntimeException('Write policies still check the role inline: ' . json_encode($inline, JSON_THROW_ON_ERROR));
        }
    }
};

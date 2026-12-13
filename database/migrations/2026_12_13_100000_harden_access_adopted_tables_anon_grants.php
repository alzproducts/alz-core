<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * anon has no USAGE on the access schema and no RLS policy on any adopted table, and alz-admin
 * reaches these tables only signed in or through the service role, so it needs no grant here.
 * RLS does not limit TRUNCATE, REFERENCES or TRIGGER, which the adopt migrations granted it.
 */
return new class extends Migration {
    private const array TABLES = [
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

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            DB::statement("REVOKE ALL ON {$table} FROM anon");
        }
    }

    public function down(): void
    {
        throw new LogicException('forward-only');
    }
};

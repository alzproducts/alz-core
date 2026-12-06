<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        $this->createIsAdmin();
        $this->createIsAdminOrManager();
    }

    public function down(): void
    {
        DB::statement('DROP FUNCTION IF EXISTS utils.is_admin_or_manager(uuid)');
        DB::statement('DROP FUNCTION IF EXISTS utils.is_admin(uuid)');
    }

    private function createIsAdmin(): void
    {
        if ($this->functionExists('utils', 'is_admin')) {
            return;
        }

        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION utils.is_admin(check_user_id UUID)
            RETURNS BOOLEAN
            LANGUAGE plpgsql
            SECURITY DEFINER
            SET search_path = public, access
            AS $$
            BEGIN
              RETURN EXISTS (
                SELECT 1
                FROM access.user_roles ur
                JOIN access.roles r ON ur.role_id = r.id
                WHERE ur.user_id = check_user_id
                AND r.name = 'admin'
              );
            END;
            $$
        SQL);

        DB::statement('GRANT EXECUTE ON FUNCTION utils.is_admin(UUID) TO authenticated');
    }

    private function createIsAdminOrManager(): void
    {
        if ($this->functionExists('utils', 'is_admin_or_manager')) {
            return;
        }

        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION utils.is_admin_or_manager(check_user_id UUID)
            RETURNS BOOLEAN
            LANGUAGE plpgsql
            SECURITY DEFINER
            SET search_path = public, access
            AS $$
            BEGIN
              RETURN EXISTS (
                SELECT 1
                FROM access.user_roles ur
                JOIN access.roles r ON ur.role_id = r.id
                WHERE ur.user_id = check_user_id
                AND r.name IN ('admin', 'manager')
              );
            END;
            $$
        SQL);

        DB::statement('GRANT EXECUTE ON FUNCTION utils.is_admin_or_manager(UUID) TO authenticated');
    }

    private function functionExists(string $schema, string $functionName): bool
    {
        $result = DB::selectOne(
            'SELECT EXISTS (
                SELECT 1 FROM information_schema.routines
                WHERE routine_schema = ?
                AND routine_name = ?
            ) as exists',
            [$schema, $functionName],
        );

        return $result->exists;
    }
};

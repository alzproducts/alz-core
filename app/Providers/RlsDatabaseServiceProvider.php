<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use RuntimeException;

final class RlsDatabaseServiceProvider extends ServiceProvider
{
    private const string CLEAR_JWT_CLAIMS_SQL = "SELECT set_config('request.jwt.claims', '{}', false)";

    public function boot(): void
    {
        $this->registerRlsGuard();
        $this->resetJwtClaimsBeforeEachAdminQuery();
    }

    private function registerRlsGuard(): void
    {
        DB::connection('pgsql_rls')->beforeExecuting(static function (
            string $query,
            array $bindings,
            Connection $connection,
        ): void {
            $userId = Context::get('rls_user_id');

            if ($userId === null) {
                throw new RuntimeException(
                    'RLS user context not set. Either:'
                    . ' (1) Set Context::add(\'rls_user_id\', $userId) before queries, or'
                    . ' (2) Use DB::connection(\'pgsql\') for migrations/seeders, or'
                    . ' (3) Use DB::connection(\'pgsql_admin\') for admin operations.',
                );
            }
        });
    }

    private function resetJwtClaimsBeforeEachAdminQuery(): void
    {
        DB::connection('pgsql_admin')->beforeExecuting(static function (
            string $query,
            array $bindings,
            Connection $connection,
        ): void {
            $connection->getPdo()->exec(self::CLEAR_JWT_CLAIMS_SQL);
        });
    }
}

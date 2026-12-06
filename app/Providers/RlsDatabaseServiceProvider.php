<?php

declare(strict_types=1);

namespace App\Providers;

use App\Infrastructure\Database\Enums\ConnectionSessionGuard;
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
        foreach (self::guardedConnections() as $name => $guard) {
            DB::connection($name)->beforeExecuting(match ($guard) {
                ConnectionSessionGuard::RequireRlsUser => self::requireRlsUser(...),
                ConnectionSessionGuard::ResetJwtClaims => self::resetJwtClaims(...),
            });
        }
    }

    /**
     * @return array<string, ConnectionSessionGuard>
     */
    private static function guardedConnections(): array
    {
        $guards = [];

        foreach (\config()->array('database.connections') as $name => $connection) {
            $guard = \is_array($connection) ? ($connection[ConnectionSessionGuard::CONFIG_KEY] ?? null) : null;

            if ($guard instanceof ConnectionSessionGuard) {
                $guards[(string) $name] = $guard;
            }
        }

        return $guards;
    }

    /**
     * @param array<mixed> $bindings
     */
    private static function requireRlsUser(string $query, array $bindings, Connection $connection): void
    {
        if (Context::get('rls_user_id') === null) {
            throw new RuntimeException(
                'RLS user context not set. Either:'
                . ' (1) Set Context::add(\'rls_user_id\', $userId) before queries, or'
                . ' (2) Use DB::connection(\'pgsql\') for migrations/seeders, or'
                . ' (3) Use DB::connection(\'pgsql_admin\') for admin operations.',
            );
        }
    }

    /**
     * @param array<mixed> $bindings
     */
    private static function resetJwtClaims(string $query, array $bindings, Connection $connection): void
    {
        $connection->getPdo()->exec(self::CLEAR_JWT_CLAIMS_SQL);
    }
}

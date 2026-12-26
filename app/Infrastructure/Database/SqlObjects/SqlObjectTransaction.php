<?php

declare(strict_types=1);

namespace App\Infrastructure\Database\SqlObjects;

use Closure;
use Illuminate\Database\Connection;
use Illuminate\Support\Sleep;
use PDOException;
use Throwable;

/**
 * One transaction for work that drops objects in use: it holds up their readers for at most LOCK_TIMEOUT an attempt.
 */
final readonly class SqlObjectTransaction
{
    private const string LOCK_TIMEOUT = '500ms';

    private const int ATTEMPTS = 30;

    private const int PAUSE_MILLISECONDS = 500;

    private const array LOCK_SQL_STATES = ['55P03', '40P01'];

    /**
     * @param Closure(): void $work
     *
     * @param-immediately-invoked-callable $work
     *
     * @throws Throwable
     */
    public static function run(Connection $connection, Closure $work): void
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                $connection->transaction(static fn() => self::withSettings($connection, $work));

                return;
            } catch (Throwable $e) {
                if ($attempt === self::ATTEMPTS || ! self::isLockFailure($e)) {
                    throw $e;
                }

                Sleep::for(self::PAUSE_MILLISECONDS)->milliseconds();
            }
        }
    }

    /**
     * @param Closure(): void $work
     *
     * @param-immediately-invoked-callable $work
     */
    private static function withSettings(Connection $connection, Closure $work): void
    {
        /** @var object{search_path: string, lock_timeout: string} $previous */
        $previous = $connection->selectOne(
            "SELECT current_setting('search_path') AS search_path, current_setting('lock_timeout') AS lock_timeout",
        );
        self::set($connection, '', self::LOCK_TIMEOUT);
        $connection->select("SELECT pg_advisory_xact_lock(hashtext('utils.sql_object_versions'))");
        $work();
        // intentional: local settings outlast a nested transaction, so a caller's own transaction gets its back.
        self::set($connection, $previous->search_path, $previous->lock_timeout);
    }

    private static function set(Connection $connection, string $searchPath, string $lockTimeout): void
    {
        $connection->select(
            "SELECT set_config('search_path', ?, true), set_config('lock_timeout', ?, true)",
            [$searchPath, $lockTimeout],
        );
    }

    private static function isLockFailure(Throwable $e): bool
    {
        $cause = $e instanceof PDOException ? $e : $e->getPrevious();

        return $cause instanceof PDOException && \in_array((string) $cause->getCode(), self::LOCK_SQL_STATES, true);
    }
}

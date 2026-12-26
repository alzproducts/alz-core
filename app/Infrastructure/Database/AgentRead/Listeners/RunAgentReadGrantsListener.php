<?php

declare(strict_types=1);

namespace App\Infrastructure\Database\AgentRead\Listeners;

use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Infrastructure\Database\SqlObjects\SqlObjectSynchroniser;
use App\Infrastructure\Database\SqlObjects\SqlObjectTransaction;
use Illuminate\Database\Connection;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Events\MigrationsEnded;
use Illuminate\Database\Events\NoPendingMigrations;
use PDOException;
use Throwable;

final readonly class RunAgentReadGrantsListener
{
    public function __construct(
        private DatabaseManager $databases,
        private SqlObjectSynchroniser $sqlObjects,
    ) {}

    /**
     * @throws Throwable
     */
    public function handle(MigrationsEnded|NoPendingMigrations $event): void
    {
        if ($event->method !== 'up') {
            return;
        }

        if ($event instanceof MigrationsEnded && ($event->options['pretend'] ?? false) === true) {
            return;
        }

        $connection = $this->databases->connection('pgsql');

        SqlObjectTransaction::run($connection, function () use ($connection): void {
            $this->sqlObjects->sync($connection);
            self::applyGrants($connection);
        });
    }

    /**
     * @throws DatabaseOperationFailedException
     */
    private static function applyGrants(Connection $connection): void
    {
        // intentional: exec() runs the file's many statements; unprepared() takes only a literal-string.
        try {
            $connection->getPdo()->exec((string) \file_get_contents(\database_path('agent-read/grants.sql')));
        } catch (PDOException $e) {
            throw new DatabaseOperationFailedException('agent read grants', $e->getMessage(), $e);
        }
    }
}

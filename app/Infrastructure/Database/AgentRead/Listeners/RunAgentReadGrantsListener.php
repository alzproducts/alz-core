<?php

declare(strict_types=1);

namespace App\Infrastructure\Database\AgentRead\Listeners;

use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Events\MigrationsEnded;
use Illuminate\Database\Events\NoPendingMigrations;
use PDOException;

/**
 * Runs the Read allowlist, database/agent-read/grants.sql, after every forward migrate, a run with nothing pending
 * included, so the Agent database login's grants are exactly that file's on every database alz-core migrates.
 */
final readonly class RunAgentReadGrantsListener
{
    public function __construct(private DatabaseManager $databases) {}

    /**
     * @throws DatabaseOperationFailedException
     */
    public function handle(MigrationsEnded|NoPendingMigrations $event): void
    {
        if ($event->method !== 'up') {
            return;
        }

        if ($event instanceof MigrationsEnded && ($event->options['pretend'] ?? false) === true) {
            return;
        }

        $grants = (string) \file_get_contents(\database_path('agent-read/grants.sql'));

        // intentional: one multi-statement exec, which Postgres runs as a single transaction (the revokes never commit
        // without the grants); unprepared() takes only a literal-string.
        try {
            $this->databases->connection('pgsql')->getPdo()->exec($grants);
        } catch (PDOException $e) {
            throw new DatabaseOperationFailedException('agent read grants', $e->getMessage(), $e);
        }
    }
}

<?php

declare(strict_types=1);

namespace Tests;

use DG\BypassFinals;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Override;

abstract class TestCase extends BaseTestCase
{
    /** bin/install-env's CLOSED_PORT. */
    private const string CLOSED_WORKTREE_PORT = '9';

    #[Override]
    protected function setUp(): void
    {
        // intentional: PHPStan RuleTestCase (BetterReflection FileReadTrapStreamWrapper) restores the native
        // file:// wrapper, silently disabling BypassFinals for the rest of the worker; enable() re-registers it.
        BypassFinals::enable();
        parent::setUp();
        Http::preventStrayRequests();
    }

    /** @return array<class-string, class-string> */
    #[Override]
    protected function setUpTraits(): array
    {
        $this->refuseTheClosedWorktreePort();

        return parent::setUpTraits();
    }

    private function refuseTheClosedWorktreePort(): void
    {
        $databaseTraits = [
            DatabaseMigrations::class, DatabaseTransactions::class, DatabaseTruncation::class,
            LazilyRefreshDatabase::class, RefreshDatabase::class,
        ];
        if (\array_intersect($databaseTraits, \class_uses_recursive(static::class)) === []) {
            return;
        }

        $connection = Config::string('database.default');
        if ((string) Config::get("database.connections.{$connection}.port") !== self::CLOSED_WORKTREE_PORT) {
            return;
        }

        self::fail(
            "This worktree's .env points at no database (DB_PORT=" . self::CLOSED_WORKTREE_PORT . '). '
            . 'Run make db-up once, then run tests through make test or bin/worktree-db vendor/bin/pest <path>.',
        );
    }
}

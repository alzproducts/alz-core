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
use Tests\Support\BypassFinals\BypassFinalsSwitch;

abstract class TestCase extends BaseTestCase
{
    private static ?string $closedWorktreePort = null;

    #[Override]
    protected function setUp(): void
    {
        // intentional: PHPStan RuleTestCase (BetterReflection FileReadTrapStreamWrapper) restores the native
        // file:// wrapper, silently disabling BypassFinals for the rest of the worker; enable() re-registers it.
        if (BypassFinalsSwitch::isOn()) {
            BypassFinals::enable();
        }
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
        $closedPort = self::closedWorktreePort();
        if ((string) Config::get("database.connections.{$connection}.port") !== $closedPort) {
            return;
        }

        self::fail(
            "This worktree's .env points at no database (DB_PORT={$closedPort}). "
            . 'Run make db-up once, then run tests through make test or bin/worktree-db vendor/bin/pest <path>.',
        );
    }

    private static function closedWorktreePort(): string
    {
        if (self::$closedWorktreePort !== null) {
            return self::$closedWorktreePort;
        }

        $installEnv = (string) \file_get_contents(\dirname(__DIR__) . '/bin/install-env');
        if (\preg_match('/^CLOSED_PORT=(\d+)$/m', $installEnv, $match) !== 1) {
            self::fail('bin/install-env no longer sets CLOSED_PORT=<port>; update Tests\TestCase::closedWorktreePort().');
        }

        return self::$closedWorktreePort = $match[1];
    }
}

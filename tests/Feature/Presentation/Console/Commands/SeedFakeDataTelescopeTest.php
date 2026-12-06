<?php

declare(strict_types=1);

namespace Tests\Feature\Presentation\Console\Commands;

use Laravel\Telescope\Telescope;
use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use ReflectionMethod;
use Tests\TestCase;

#[CoversNothing]
final class SeedFakeDataTelescopeTest extends TestCase
{
    /** @var array<int, string> */
    private array $argv = [];

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        /** @var array<int, string> $argv */
        $argv = $_SERVER['argv'] ?? [];
        $this->argv = $argv;
    }

    #[Override]
    protected function tearDown(): void
    {
        $_SERVER['argv'] = $this->argv;

        parent::tearDown();
    }

    #[Test]
    public function telescope_does_not_record_the_seed_command(): void
    {
        self::assertFalse($this->recordsCommand('dev:seed-fake'));
    }

    #[Test]
    public function telescope_still_records_other_commands(): void
    {
        self::assertTrue($this->recordsCommand('db:ping'));
    }

    private function recordsCommand(string $command): bool
    {
        $_SERVER['argv'] = ['artisan', $command];

        // intentional: Telescope decides at boot from argv; this protected check is that decision.
        $approved = new ReflectionMethod(Telescope::class, 'runningApprovedArtisanCommand');

        return (bool) $approved->invoke(null, $this->app);
    }
}

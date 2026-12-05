<?php

declare(strict_types=1);

namespace Tests\Unit\Static;

use App\Presentation\Console\Commands\Dev\SeedFakeDataCommand;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Yaml\Yaml;
use Tests\TestCase;
use Tests\Unit\Static\Support\TrackedFiles;

#[CoversClass(SeedFakeDataCommand::class)]
#[Group('repo-static')]
final class VerifyComposeSeedNetworkTest extends TestCase
{
    #[Test]
    public function the_seed_shares_the_pgsql_network_because_the_seeder_refuses_the_stack_db_host(): void
    {
        /** @var array{services: array<string, array{network_mode?: string, environment?: array<string, mixed>}>} $compose */
        $compose = Yaml::parse(TrackedFiles::reader(\dirname(__DIR__, 3))('.agents/skills/verify/compose.yaml'));
        $seed = $compose['services']['seed'];
        $stackHost = $compose['services']['app']['environment']['DB_HOST'] ?? null;
        self::assertIsString($stackHost);

        self::assertSame('service:pgsql', $seed['network_mode'] ?? null);
        self::assertSame('127.0.0.1', $seed['environment']['DB_HOST'] ?? null);
        self::assertSame('Refusing to seed: the default database connection host is not a loopback address.', $this->guardFailureFor($stackHost));
        self::assertNotSame('Refusing to seed: the default database connection host is not a loopback address.', $this->guardFailureFor('127.0.0.1'));
    }

    private function guardFailureFor(string $host): ?string
    {
        $connection = \config()->string('database.default');
        \config(["database.connections.{$connection}.host" => $host, "database.connections.{$connection}.url" => null]);

        return SeedFakeDataCommand::guardFailure();
    }
}

<?php

declare(strict_types=1);

namespace App\Presentation\Console\Commands\Dev;

use App\DevTools\Catalog\LocalSeedTarget;
use Illuminate\Console\Command;
use Throwable;

final class SeedFakeDataCommand extends Command
{
    public const int DEFAULT_FAKER_SEED = 252;

    private const string SEEDER = 'Database\\Seeders\\FakeDataSeeder';

    protected $signature = 'dev:seed-fake
        {--fresh : Truncate the slice tables before seeding}
        {--dry-run : Generate the slices and print per-table counts without writing}
        {--seed= : Faker seed (defaults to SEED_FAKER_SEED, then a fixed seed)}
        {--profile= : Orders profile JSON that shapes the bulk orders; without it, synthetic ranges}';

    protected $description = 'Seed synthetic production-shaped products and orders slices into the local database';

    public function handle(): int
    {
        $refusal = LocalSeedTarget::refusal();

        if ($refusal !== null) {
            return $this->refuse($refusal);
        }

        $seed = $this->resolveSeed();

        if ($seed === null) {
            return $this->rejectSeed();
        }

        return $this->migrateAndSeed($seed);
    }

    private function migrateAndSeed(int $seed): int
    {
        $dryRun = $this->option('dry-run') === true;

        if (! $dryRun && $this->call('migrate') !== self::SUCCESS) {
            $this->error('Migrations failed; nothing was seeded.');

            return self::FAILURE;
        }

        $this->configureSeed($seed, $dryRun);

        return $this->runSeeder();
    }

    private function configureSeed(int $seed, bool $dryRun): void
    {
        $profile = $this->option('profile');

        \config(['local-development.seed' => [
            'faker_seed' => $seed,
            'fresh' => $this->option('fresh'),
            'dry_run' => $dryRun,
            'profile' => \is_string($profile) && $profile !== '' ? $profile : null,
        ]]);
    }

    private function refuse(string $refusal): int
    {
        $this->error($refusal);
        $this->line('  Check: APP_ENV, DB_HOST, DB_URL and SHOPWIRED_SALE_CATEGORY_ID (see .env.example)');

        return self::FAILURE;
    }

    private function rejectSeed(): int
    {
        $this->error('The faker seed must be a non-negative integer.');
        $this->line('  Check: --seed and SEED_FAKER_SEED');

        return self::FAILURE;
    }

    private function runSeeder(): int
    {
        try {
            $exitCode = $this->call('db:seed', ['--class' => self::SEEDER, '--force' => true]);
        } catch (Throwable $e) {
            $this->error('Seeding failed: ' . $e->getMessage());
            $this->line('  Check: re-run with --fresh to replace an existing slice');

            return self::FAILURE;
        }

        if ($exitCode !== self::SUCCESS) {
            $this->error('Seeding failed.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    private function resolveSeed(): ?int
    {
        $option = $this->option('seed');
        $configured = \config()->get('local-development.seed.faker_seed');

        $raw = match (true) {
            \is_string($option) && $option !== '' => $option,
            \is_int($configured) => (string) $configured,
            \is_string($configured) && $configured !== '' => $configured,
            default => (string) self::DEFAULT_FAKER_SEED,
        };

        return \ctype_digit($raw) ? (int) $raw : null;
    }
}

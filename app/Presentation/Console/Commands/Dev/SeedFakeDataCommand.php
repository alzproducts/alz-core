<?php

declare(strict_types=1);

namespace App\Presentation\Console\Commands\Dev;

use Illuminate\Console\Command;
use Illuminate\Support\ConfigurationUrlParser;
use InvalidArgumentException;
use Throwable;

/**
 * Seed the local database with synthetic, production-shaped products and orders slices.
 *
 * Local and testing environments against a loopback database only. No sync job is dispatched
 * and no external API is called.
 *
 * Synthetic data is the only local data source: no command copies production into a checkout,
 * because scrubbing PII is easy to get wrong, an agent in a local checkout could run it, and real
 * records would reference SKUs missing from the fake catalog. A profile holds counts and
 * distributions only; one holding commercially sensitive aggregates (the orders profile's price
 * tuples) stays gitignored under `examples/seed-profile/`. `make test-integration` and the
 * products-list perf eval run on this dataset, so a seed slice is part of their contract.
 */
final class SeedFakeDataCommand extends Command
{
    public const int DEFAULT_FAKER_SEED = 252;

    /**
     * intentional: repeats the seeder's singleton slot bounds — app/ must not import Database\Seeders.
     */
    private const int SALE_CATEGORY_SLOT_MIN = 2_000_000_000;

    private const int SALE_CATEGORY_SLOT_MAX = 2_000_000_099;

    private const array LOOPBACK_HOSTS = ['127.0.0.1', 'localhost', '::1'];

    private const string SEEDER = 'Database\\Seeders\\FakeDataSeeder';

    protected $signature = 'dev:seed-fake
        {--fresh : Truncate the slice tables before seeding}
        {--dry-run : Generate the slices and print per-table counts without writing}
        {--seed= : Faker seed (defaults to SEED_FAKER_SEED, then a fixed seed)}
        {--profile= : Orders profile JSON that shapes the bulk orders; without it, synthetic ranges}';

    protected $description = 'Seed synthetic production-shaped products and orders slices into the local database';

    /**
     * The reason seeding is refused here, or null when it may run.
     */
    public static function guardFailure(): ?string
    {
        if (! \app()->environment('local', 'testing')) {
            return 'Refusing to seed: the environment is not local or testing.';
        }

        $databaseFailure = self::databaseHostFailure();

        if ($databaseFailure !== null) {
            return $databaseFailure;
        }

        $saleCategoryId = \config()->get('shopwired.sale_category_id');

        if (! \is_int($saleCategoryId) || $saleCategoryId < self::SALE_CATEGORY_SLOT_MIN || $saleCategoryId > self::SALE_CATEGORY_SLOT_MAX) {
            return 'Refusing to seed: the sale category ID is outside the seed\'s reserved slots 2000000000-2000000099.';
        }

        return null;
    }

    private static function databaseHostFailure(): ?string
    {
        $connection = \config()->array('database.connections.' . \config()->string('database.default'));

        if (! self::isLoopback($connection['host'] ?? null)) {
            return 'Refusing to seed: the default database connection host is not a loopback address.';
        }

        if (! self::urlIsLoopback($connection['url'] ?? null)) {
            return 'Refusing to seed: the default database connection URL does not name a loopback host.';
        }

        return null;
    }

    /**
     * A blank URL passes. Any other URL must name a loopback host, and the host Laravel's connector
     * resolves from it must be loopback too, since a `?host=` query option overrides the authority.
     */
    private static function urlIsLoopback(mixed $url): bool
    {
        if ($url === null || $url === '') {
            return true;
        }

        if (! \is_string($url) || ! self::isLoopback(\parse_url($url, PHP_URL_HOST))) {
            return false;
        }

        try {
            return self::isLoopback(new ConfigurationUrlParser()->parseConfiguration(['url' => $url])['host'] ?? null);
        } catch (InvalidArgumentException) {
            return false;
        }
    }

    private static function isLoopback(mixed $host): bool
    {
        return \is_string($host) && \in_array(\mb_trim($host, '[]'), self::LOOPBACK_HOSTS, true);
    }

    public function handle(): int
    {
        $seed = $this->preflightSeed();

        if ($seed === null) {
            return self::FAILURE;
        }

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

    /**
     * The faker seed to use, or null (with the reason printed) when seeding must not start.
     */
    private function preflightSeed(): ?int
    {
        $failure = self::guardFailure();

        if ($failure !== null) {
            $this->error($failure);
            $this->line('  Check: APP_ENV, DB_HOST, DB_URL and SHOPWIRED_SALE_CATEGORY_ID (see .env.example)');

            return null;
        }

        $seed = $this->resolveSeed();

        if ($seed === null) {
            $this->error('The faker seed must be a non-negative integer.');
            $this->line('  Check: --seed and SEED_FAKER_SEED');
        }

        return $seed;
    }

    private function runSeeder(): int
    {
        try {
            $exitCode = $this->call('db:seed', ['--class' => self::SEEDER, '--force' => true]);
        } catch (Throwable $e) { // @ignoreException - delivery boundary: report any seeder failure to the operator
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

<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Operations;

use App\Application\Contracts\Operations\PricePeriodRepositoryInterface;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Operations\ValueObjects\PriceSnapshot;
use App\Infrastructure\Operations\Models\PricePeriodModel;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Process\Process;
use Tests\TestCase;

final class PricePeriodTest extends TestCase
{
    private const string SKU = 'AUDIT-PP-1';

    protected function tearDown(): void
    {
        DB::table('operations.price_periods')->where('sku', self::SKU)->delete();
        parent::tearDown();
    }

    #[Test]
    public function two_overlapping_jobs_both_record_their_price(): void
    {
        $repo = $this->app->make(PricePeriodRepositoryInterface::class);
        $repo->recordPriceChange(self::snap(9.0, '10:00'));

        DB::beginTransaction();
        $repo->recordPriceChange(self::snap(10.0, '11:00'));

        // job B, in its own process, waits for job A's commit
        $b = new Process(['php', '-r', <<<'PHP'
            require 'vendor/autoload.php';
            $app = require 'bootstrap/app.php';
            $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
            try {
                $app->make(App\Application\Contracts\Operations\PricePeriodRepositoryInterface::class)->recordPriceChange(
                    new App\Domain\Operations\ValueObjects\PriceSnapshot(App\Domain\Catalog\Product\ValueObjects\Sku::fromString('AUDIT-PP-1'), 12.0, null, 12.0, true, new DateTimeImmutable('2026-03-01 12:00')));
                echo 'SAVED';
            } catch (Throwable $e) { echo get_class($e), ' permanent=', var_export($e instanceof App\Domain\Exceptions\AbstractInfrastructureException || str_contains(implode(',', class_parents($e)), 'AbstractInfrastructureException'), true); }
            PHP], \base_path());
        $b->start();
        self::waitUntilBlockedByThisTransaction($b);
        DB::commit();
        $b->wait();

        self::assertSame('SAVED', $b->getOutput(), $b->getErrorOutput());
        self::assertEquals(12.0, self::currentPrice());
        self::assertSame([[9.0, '10:00', '11:00'], [10.0, '11:00', '12:00'], [12.0, '12:00', null]], self::periods());
    }

    #[Test]
    public function an_older_change_recorded_late_does_not_become_the_current_price(): void
    {
        $repo = $this->app->make(PricePeriodRepositoryInterface::class);
        $repo->recordPriceChange(self::snap(9.0, '10:00'));
        $repo->recordPriceChange(self::snap(12.0, '12:00'));
        $repo->recordPriceChange(self::snap(10.0, '11:00')); // the £10 change came first, its job was retried
        self::assertEquals(12.0, self::currentPrice());
        self::assertSame([[9.0, '10:00', '11:00'], [10.0, '11:00', '12:00'], [12.0, '12:00', null]], self::periods());
    }

    #[Test]
    public function a_change_older_than_every_recorded_one_ends_where_the_first_begins(): void
    {
        $repo = $this->app->make(PricePeriodRepositoryInterface::class);
        $repo->recordPriceChange(self::snap(12.0, '12:00'));
        $repo->recordPriceChange(self::snap(10.0, '11:00'));
        self::assertSame([[10.0, '11:00', '12:00'], [12.0, '12:00', null]], self::periods());
    }

    private static function snap(float $p, string $changedAt): PriceSnapshot
    {
        return new PriceSnapshot(Sku::fromString(self::SKU), $p, null, $p, true, new DateTimeImmutable('2026-03-01 ' . $changedAt));
    }

    private static function currentPrice(): float
    {
        return (float) DB::table('operations.price_periods')->where('sku', self::SKU)->whereNull('effective_to')->value('effective_price_gross');
    }

    /**
     * @return list<array{float, string, string|null}> price, start and end time, oldest first
     */
    private static function periods(): array
    {
        return \array_values(PricePeriodModel::query()->where('sku', self::SKU)->orderBy('effective_from')->get()
            ->map(static fn(PricePeriodModel $period): array => [
                $period->effective_price_gross,
                $period->effective_from->format('H:i'),
                $period->effective_to?->format('H:i'),
            ])->all());
    }

    private static function waitUntilBlockedByThisTransaction(Process $process): void
    {
        $deadline = \microtime(true) + 20;
        while (\microtime(true) < $deadline && $process->isRunning()
            && DB::scalar('SELECT count(*) FROM pg_locks WHERE NOT granted AND pg_backend_pid() = ANY(pg_blocking_pids(pid))') === 0) {
            \usleep(50_000);
        }
    }
}

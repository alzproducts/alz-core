<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\QuickBooks;

use App\Application\QuickBooks\OrderSync\DTOs\OrderSyncRunCountsDTO;
use App\Application\QuickBooks\OrderSync\DTOs\RequestedOrderSyncRunDTO;
use App\Application\QuickBooks\OrderSync\Enums\OrderSyncTrigger;
use App\Infrastructure\QuickBooks\EloquentOrderSyncRunRepository;
use Closure;
use DateTimeImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(EloquentOrderSyncRunRepository::class)]
final class EloquentOrderSyncRunRepositoryTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * @return iterable<string, array{Closure(EloquentOrderSyncRunRepository, string): void}>
     */
    public static function tallyWrites(): iterable
    {
        $counts = new OrderSyncRunCountsDTO(1, 0, 0, 0, 0);

        yield 'addOpenJob' => [static fn(EloquentOrderSyncRunRepository $runs, string $id) => $runs->addOpenJob($id)];
        yield 'removeOpenJob' => [static fn(EloquentOrderSyncRunRepository $runs, string $id) => $runs->removeOpenJob($id)];
        yield 'markStarted' => [static fn(EloquentOrderSyncRunRepository $runs, string $id) => $runs->markStarted($id)];
        yield 'endJob' => [static fn(EloquentOrderSyncRunRepository $runs, string $id) => $runs->endJob($id, $counts, false)];
        yield 'endRangeJob' => [static fn(EloquentOrderSyncRunRepository $runs, string $id) => $runs->endRangeJob($id, 3)];
        yield 'addCounts' => [static fn(EloquentOrderSyncRunRepository $runs, string $id) => $runs->addCounts($id, $counts, true)];
        yield 'failRequest' => [static fn(EloquentOrderSyncRunRepository $runs, string $id) => $runs->failRequest($id)];
    }

    /**
     * @param Closure(EloquentOrderSyncRunRepository, string): void $write
     */
    #[Test]
    #[DataProvider('tallyWrites')]
    public function every_tally_write_is_one_update_reading_the_row_as_it_was(Closure $write): void
    {
        $runs = $this->app->make(EloquentOrderSyncRunRepository::class);
        $runId = (string) Str::uuid();
        $runs->record(new RequestedOrderSyncRunDTO($runId, OrderSyncTrigger::Manual, false, null, [1], 1, new DateTimeImmutable()));

        self::assertSame(['update'], $this->statementsRunBy(static fn() => $write($runs, $runId)));
    }

    #[Test]
    public function an_untracked_run_id_writes_nothing(): void
    {
        $runs = $this->app->make(EloquentOrderSyncRunRepository::class);

        self::assertSame([], $this->statementsRunBy(static function () use ($runs): void {
            $runs->addOpenJob(null);
            $runs->markStarted('catch-up');
            $runs->endJob(null, OrderSyncRunCountsDTO::zero(), true);
        }));
    }

    /**
     * @param Closure(): void $writes
     *
     * @return list<string> the leading keyword of each statement run
     */
    private function statementsRunBy(Closure $writes): array
    {
        $statements = [];
        DB::listen(static function (QueryExecuted $query) use (&$statements): void {
            $statements[] = \mb_strtolower(\strtok(\mb_ltrim($query->sql), ' ') ?: '');
        });

        $writes();

        return $statements;
    }
}

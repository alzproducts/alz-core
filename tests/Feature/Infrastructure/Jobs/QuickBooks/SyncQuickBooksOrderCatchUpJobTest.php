<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Jobs\QuickBooks;

use App\Application\Contracts\QuickBooks\OrderSyncDispatcherInterface;
use App\Application\Contracts\QuickBooks\OrderSyncRunRepositoryInterface;
use App\Application\Contracts\QuickBooks\QuickBooksAccessTokenCacheInterface;
use App\Application\Contracts\QuickBooks\QuickBooksConnectionRepositoryInterface;
use App\Application\Contracts\QuickBooks\QuickBooksOrderPostingInterface;
use App\Application\QuickBooks\OrderSync\DTOs\OrderChunkRunDTO;
use App\Application\QuickBooks\OrderSync\DTOs\OrderRangeRunDTO;
use App\Application\QuickBooks\OrderSync\DTOs\OrderSyncChunkDTO;
use App\Application\QuickBooks\OrderSync\DTOs\OrderSyncResultDTO;
use App\Application\QuickBooks\OrderSync\DTOs\PostableDocumentDTO;
use App\Application\QuickBooks\OrderSync\DTOs\RequestedOrderSyncRunDTO;
use App\Application\QuickBooks\OrderSync\Enums\OrderSyncTrigger;
use App\Application\QuickBooks\OrderSync\Enums\SyncOutcome;
use App\Application\QuickBooks\OrderSync\Results\CatchUpOrderSyncResult;
use App\Application\QuickBooks\OrderSync\Results\OrderSyncResultsResult;
use App\Application\QuickBooks\OrderSync\UseCases\RunCatchUpOrderSyncUseCase;
use App\Application\QuickBooks\OrderSync\UseCases\SyncOrderChunkUseCase;
use App\Domain\Access\ValueObjects\ApiKeyToken;
use App\Domain\Exceptions\InvalidConfigurationException;
use App\Domain\QuickBooks\OrderSync\Enums\DocType;
use App\Domain\QuickBooks\ValueObjects\QuickBooksConnection;
use App\Domain\ValueObjects\DateRange;
use App\Infrastructure\Jobs\QuickBooks\SyncQuickBooksOrderCatchUpJob;
use App\Infrastructure\Jobs\QuickBooks\SyncQuickBooksOrderChunkJob;
use App\Infrastructure\QuickBooks\Dispatchers\QueuedOrderSyncDispatcher;
use App\Infrastructure\QuickBooks\QuickBooksConfig;
use App\Infrastructure\QuickBooks\QuickBooksOrderChunkSlot;
use Carbon\CarbonImmutable;
use Closure;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\NullLogger;
use RuntimeException;
use stdClass;
use Tests\Feature\Concerns\InsertsSourceOrders;
use Tests\Feature\Concerns\RunsQueuedJobs;
use Tests\Fixtures\QuickBooks\FakeQuickBooksOrderPosting;
use Tests\Fixtures\QuickBooks\FakeSlotRedis;
use Tests\TestCase;

/**
 * The hourly catch-up job over the candidate fixture, through the real use case and dispatcher.
 */
#[CoversClass(SyncQuickBooksOrderCatchUpJob::class)]
#[CoversClass(RunCatchUpOrderSyncUseCase::class)]
final class SyncQuickBooksOrderCatchUpJobTest extends TestCase
{
    use DatabaseTransactions;
    use InsertsSourceOrders;
    use RunsQueuedJobs;

    private const string REALM = '9130000000000001';

    private const string HANDLE_AT = '2031-07-15T12:00:00+00:00';

    private const string RECENT = '2031-07-15 10:00:00+00';

    /** intentional: the job's and this test's runs are on the 2031 clock; other writers of the table stamp the real one. */
    private const string OWN_RUNS_FROM = '2031-01-01 00:00:00+00';

    /** @var list<int> the fixture's candidates, by reference */
    private const array CANDIDATES = [890000001, 890000002, 890000003];

    /** @var list<array{string, string, array<string, mixed>}> */
    private array $logs = [];

    private FakeQuickBooksOrderPosting $posting;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->travelTo(new CarbonImmutable(self::HANDLE_AT));
        \config(['quickbooks.backfill_floor_date' => '2031-07-01']);
        DB::table('public.quickbooks_connections')->where('environment', 'sandbox')->delete();
        DB::table('quickbooks.order_syncs')->delete();
        DB::table('quickbooks.order_sync_runs')->delete();
        DB::table('quickbooks.mappings')->update(['qbo_ref_id' => 'ref-1', 'qbo_ref_name' => 'Ref 1', 'realm_id' => self::REALM]);
        DB::table('shopwired.orders')
            ->whereBetween('order_placed_at', ['2031-06-01 00:00:00+00', '2031-08-01 00:00:00+00'])
            ->update(['order_placed_at' => '1990-01-01 00:00:00+00']);
        $this->app->instance(QuickBooksOrderPostingInterface::class, $this->posting = new FakeQuickBooksOrderPosting());
        $this->app->instance(QuickBooksOrderChunkSlot::class, new QuickBooksOrderChunkSlot(new FakeSlotRedis(), new NullLogger(), 1));
        Event::listen(MessageLogged::class, function (MessageLogged $log): void {
            $this->logs[] = [$log->level, $log->message, $log->context];
        });
    }

    #[Test]
    public function the_fixture_candidates_are_queued_as_unforced_schedule_chunks(): void
    {
        $this->connect();
        $this->insertFixture();

        $this->handle();

        $chunks = $this->chunkJobs();
        self::assertCount(1, $chunks);
        self::assertSame(self::CANDIDATES, $chunks[0]->run->chunk->references);
        self::assertSame([OrderSyncTrigger::Schedule, false, self::REALM, 1], [$chunks[0]->run->chunk->trigger, $chunks[0]->run->chunk->forceRetry, $chunks[0]->run->chunk->realmId, $chunks[0]->run->attempt]);
        self::assertSame([$chunks[0]->run->chunk->runId], $this->ownRunIds());
    }

    #[Test]
    public function an_order_placed_90_minutes_before_a_handle_2_hours_after_construction_is_a_candidate(): void
    {
        $this->insertOrder(890000001, '2031-07-15 12:30:00+00');
        $job = new SyncQuickBooksOrderCatchUpJob();
        $this->travelTo(new CarbonImmutable('2031-07-15T14:00:00+00:00'));
        $this->connect();

        $this->work($job);

        self::assertSame([890000001], $this->chunkJobs()[0]->run->chunk->references);
    }

    #[Test]
    public function an_order_failing_in_a_schedule_chunk_records_its_error_with_trigger_schedule(): void
    {
        $this->connect();
        $this->insertOrder(890000001, self::RECENT, sku: 'SKU-MISSING');
        $this->posting->missingSkus = ['SKU-MISSING'];

        $this->handle();
        self::assertFalse($this->work($this->chunkJobs()[0])->hasFailed());

        $runId = $this->chunkJobs()[0]->run->chunk->runId;
        self::assertSame(
            [['trigger' => 'schedule', 'run_id' => $runId]],
            DB::table('quickbooks.order_sync_errors')
                ->whereIn('order_sync_id', DB::table('quickbooks.order_syncs')->where('realm_id', self::REALM)->whereIn('reference', self::CANDIDATES)->select('id'))
                ->get(['trigger', 'run_id'])->map(static fn(object $row): array => (array) $row)->all(),
        );
    }

    #[Test]
    public function a_schedule_chunk_posts_the_failed_item_missing_candidate_once_its_item_exists(): void
    {
        $this->connect();
        $this->insertFixture();

        $this->handle();
        self::assertFalse($this->work($this->chunkJobs()[0])->hasFailed());

        $row = DB::table('quickbooks.order_syncs')->where('realm_id', self::REALM)->where('reference', 890000003)->sole();
        self::assertInstanceOf(stdClass::class, $row);
        self::assertSame('synced', $row->status);
        self::assertNotNull($row->qbo_txn_id);
        self::assertContains($row->qbo_doc_number, \array_map(static fn(PostableDocumentDTO $document): string => $document->draft->core->docNumber, $this->posting->documents));
    }

    #[Test]
    public function the_run_row_is_first_written_queued_with_trigger_schedule_and_the_candidate_count(): void
    {
        $this->connect();
        $this->insertFixture();
        $seen = [];
        $this->dispatchThrough(function (QueuedOrderSyncDispatcher $real, OrderChunkRunDTO $run) use (&$seen): void {
            $row = $this->runRow($run->chunk->runId);
            $seen[] = [$row->trigger, $row->status, $row->candidate_count, $row->started_at];
            $real->dispatchChunk($run);
        });

        $this->handle();

        self::assertSame([['schedule', 'queued', \count(self::CANDIDATES), null]], $seen);
    }

    #[Test]
    public function a_two_chunk_run_stays_open_until_its_second_chunk_ends_then_completes(): void
    {
        $this->connect();
        $references = \range(890000101, 890000100 + OrderSyncChunkDTO::MAX_REFERENCES + 1);
        foreach ($references as $reference) {
            $this->insertOrder($reference, self::RECENT);
        }
        $this->chunkSyncsEverything();

        $this->handle();
        $chunks = $this->chunkJobs();
        self::assertCount(2, $chunks);
        self::assertSame($references, [...$chunks[0]->run->chunk->references, ...$chunks[1]->run->chunk->references]);
        self::assertSame(['queued', false, 2], $this->runState());

        $this->work($chunks[0]);
        self::assertSame(['running', false, 1], $this->runState());
        self::assertNotNull($this->runRow($chunks[0]->run->chunk->runId)->started_at);

        $this->work($chunks[1]);
        self::assertSame(['completed', true, 0], $this->runState());
        self::assertSame(\count($references), $this->runRow($chunks[0]->run->chunk->runId)->synced);
    }

    #[Test]
    public function a_throwing_second_chunk_dispatch_ends_the_run_failed_once_the_first_chunk_ends(): void
    {
        $this->connect();
        foreach (\range(890000101, 890000100 + OrderSyncChunkDTO::MAX_REFERENCES + 1) as $reference) {
            $this->insertOrder($reference, self::RECENT);
        }
        $this->chunkSyncsEverything();
        $dispatches = 0;
        $this->dispatchThrough(static function (QueuedOrderSyncDispatcher $real, OrderChunkRunDTO $run) use (&$dispatches): void {
            if (++$dispatches === 2) {
                throw new RuntimeException('test');
            }
            $real->dispatchChunk($run);
        });

        self::assertTrue($this->handle()->hasFailed());
        self::assertSame(['queued', false, 1], $this->runState());

        $this->work($this->chunkJobs()[0]);

        self::assertSame(['failed', true, 0], $this->runState());
    }

    /**
     * @return iterable<string, array{string, ?string, list<int>}>
     */
    public static function windowAges(): iterable
    {
        yield 'unsynced, placed 47 hours before' => ['2031-07-13 13:00:00+00', null, [890000001]];
        yield 'failed item_missing, placed 47 hours before' => ['2031-07-13 13:00:00+00', 'item_missing', [890000001]];
        yield 'unsynced, placed 49 hours before' => ['2031-07-13 11:00:00+00', null, []];
        yield 'unsynced, placed 30 minutes before' => ['2031-07-15 11:30:00+00', null, []];
    }

    /**
     * @param list<int> $queued
     */
    #[Test]
    #[DataProvider('windowAges')]
    public function an_order_is_queued_only_when_placed_between_48_hours_and_one_hour_before(string $placedAt, ?string $failedWith, array $queued): void
    {
        $this->connect();
        $this->insertOrder(890000001, $placedAt);
        if ($failedWith !== null) {
            $this->insertSync(890000001, 'failed', $failedWith);
        }

        $this->handle();

        self::assertSame($queued, $this->queuedReferences());
    }

    #[Test]
    public function a_floor_day_starting_inside_the_last_48_hours_excludes_an_earlier_order(): void
    {
        $this->connect();
        \config(['quickbooks.backfill_floor_date' => '2031-07-14']);
        $this->insertOrder(890000001, '2031-07-13 23:00:00+00');
        $this->insertOrder(890000002, '2031-07-13 22:59:59+00');

        $this->handle();

        self::assertSame([890000001], $this->queuedReferences());
    }

    #[Test]
    public function a_run_with_no_candidates_queues_nothing(): void
    {
        $this->connect();
        $this->insertOrder(890000001, '2031-07-15 11:30:00+00');

        $this->handle();

        $this->assertNothingRun('info', 'Skipped QuickBooks order catch-up sync', CatchUpOrderSyncResult::SKIPPED_NO_CANDIDATES);
    }

    #[Test]
    public function a_run_row_committed_by_another_session_leaves_the_dispatched_run_readable(): void
    {
        $this->connect();
        $this->insertFixture();
        $this->commitForeignRun();

        $this->handle();

        $runId = $this->chunkJobs()[0]->run->chunk->runId;
        self::assertSame(['queued', false, 1], $this->runState());
        self::assertSame(\count(self::CANDIDATES), $this->runRow($runId)->candidate_count);
        self::assertSame([$runId], $this->ownRunIds());
    }

    #[Test]
    public function a_run_row_committed_by_another_session_does_not_count_as_a_run_by_a_refused_job(): void
    {
        $this->insertFixture();
        $this->commitForeignRun();

        $this->handle();

        $this->assertNothingRun('error', 'Refused QuickBooks order catch-up sync', CatchUpOrderSyncResult::REFUSED_NO_CONNECTION);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function openScheduleRuns(): iterable
    {
        yield 'queued' => ['queued', '2031-07-15T11:00:00+00:00'];
        yield 'running, just under a day old' => ['running', '2031-07-14T12:00:01+00:00'];
    }

    #[Test]
    #[DataProvider('openScheduleRuns')]
    public function an_open_schedule_run_from_the_last_day_skips_the_run(string $status, string $requestedAt): void
    {
        $this->connect();
        $this->insertFixture();
        $runId = $this->recordRun(OrderSyncTrigger::Schedule, $status, $requestedAt);

        $this->handle();

        self::assertSame([], $this->chunkJobs());
        self::assertSame([$runId], $this->ownRunIds());
        $this->assertLogged('info', 'Skipped QuickBooks order catch-up sync', CatchUpOrderSyncResult::SKIPPED_PREVIOUS_RUN_OPEN);
    }

    /**
     * @return iterable<string, array{OrderSyncTrigger, string}>
     */
    public static function nonBlockingRuns(): iterable
    {
        yield 'a schedule run over a day old' => [OrderSyncTrigger::Schedule, '2031-07-14T11:00:00+00:00'];
        yield 'a running range run' => [OrderSyncTrigger::Range, '2031-07-15T11:00:00+00:00'];
    }

    #[Test]
    #[DataProvider('nonBlockingRuns')]
    public function a_stale_schedule_run_or_a_range_run_does_not_block_the_run(OrderSyncTrigger $trigger, string $requestedAt): void
    {
        $this->connect();
        $this->insertFixture();
        $runId = $this->recordRun($trigger, 'running', $requestedAt);

        $this->handle();

        self::assertSame(self::CANDIDATES, $this->chunkJobs()[0]->run->chunk->references);
        self::assertSame([$runId, $this->chunkJobs()[0]->run->chunk->runId], $this->ownRunIds());
        self::assertNotSame($runId, $this->chunkJobs()[0]->run->chunk->runId);
    }

    #[Test]
    public function a_blank_client_secret_outside_production_skips_the_run(): void
    {
        $this->connect();
        $this->insertFixture();
        \config(['quickbooks.client_secret' => '']);

        self::assertFalse($this->handle()->hasFailed());

        $this->assertNothingRun('info', 'Skipped QuickBooks order catch-up sync', 'credentials_unset');
    }

    #[Test]
    public function a_blank_client_secret_in_production_fails_the_run_with_a_configuration_error(): void
    {
        $this->connect();
        $this->insertFixture();
        \config(['quickbooks.client_secret' => '']);
        $this->app->detectEnvironment(static fn(): string => 'production');

        self::assertTrue($this->handle()->hasFailed());

        self::assertSame([], $this->chunkJobs());
        self::assertSame([], $this->ownRunIds());
        self::assertContains(
            InvalidConfigurationException::class,
            \array_map(static fn(array $log): mixed => $log[2]['exception'] ?? null, \array_filter($this->logs, static fn(array $log): bool => $log[1] === 'QuickBooks order catch-up run failed')),
        );
    }

    #[Test]
    public function no_stored_connection_refuses_the_run(): void
    {
        $this->insertFixture();

        $this->handle();

        $this->assertNothingRun('error', 'Refused QuickBooks order catch-up sync', CatchUpOrderSyncResult::REFUSED_NO_CONNECTION);
    }

    #[Test]
    public function an_unresolved_mapping_key_refuses_the_run_naming_it(): void
    {
        $this->connect();
        $this->insertFixture();
        $key = DB::table('quickbooks.mappings')->orderBy('key')->value('key');
        self::assertIsString($key);
        DB::table('quickbooks.mappings')->where('key', $key)->update(['qbo_ref_id' => null, 'qbo_ref_name' => null]);

        $this->handle();

        $context = $this->assertNothingRun('error', 'Refused QuickBooks order catch-up sync', CatchUpOrderSyncResult::REFUSED_MAPPINGS_UNRESOLVED);
        self::assertSame([$key], $context['missing_keys']);
    }

    #[Test]
    public function a_rejected_token_refresh_refuses_the_run(): void
    {
        $this->saveConnection();
        $this->insertFixture();
        Http::fake([QuickBooksConfig::TOKEN_URL => Http::response(['error' => 'invalid_grant'], 400)]);

        $this->handle();

        $this->assertNothingRun('error', 'Refused QuickBooks order catch-up sync', CatchUpOrderSyncResult::REFUSED_TOKEN_REJECTED);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function refusedSettings(): iterable
    {
        yield 'floor unset' => [['quickbooks.backfill_floor_date' => null], CatchUpOrderSyncResult::REFUSED_FLOOR_UNSET];
        yield 'floor not a date' => [['quickbooks.backfill_floor_date' => '01/07/2031'], CatchUpOrderSyncResult::REFUSED_FLOOR_MALFORMED];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[Test]
    #[DataProvider('refusedSettings')]
    public function a_missing_or_malformed_floor_refuses_the_run(array $config, string $reason): void
    {
        $this->connect();
        $this->insertFixture();
        \config($config);

        $this->handle();

        $this->assertNothingRun('error', 'Refused QuickBooks order catch-up sync', $reason);
    }

    /**
     * intentional: its own session autocommits, so this test's transaction sees the row and its rollback keeps it.
     */
    private function commitForeignRun(): void
    {
        \config(['database.connections.foreign_session' => \config('database.connections.' . DB::getDefaultConnection())]);
        $session = DB::connection('foreign_session');
        $runId = (string) Str::uuid();
        $this->beforeApplicationDestroyed(static function () use ($session, $runId): void {
            $session->table('quickbooks.order_sync_runs')->where('id', $runId)->delete();
            $session->disconnect();
        });
        $session->table('quickbooks.order_sync_runs')->insert([
            'id' => $runId,
            'trigger' => OrderSyncTrigger::Schedule->value,
            'force_retry' => false,
            'candidate_count' => 99,
            'requested_at' => '2026-01-01 00:00:00+00',
        ]);
    }

    private function insertFixture(): void
    {
        foreach (self::CANDIDATES as $reference) {
            $this->insertOrder($reference, self::RECENT);
        }
        $this->insertSync(890000002, 'pending', null);
        $this->insertSync(890000003, 'failed', 'item_missing');
        $this->insertOrder(890000004, '2031-07-05 10:00:00+00');
        foreach ([890000005 => ['synced', null], 890000006 => ['failed', 'qbo_validation']] as $reference => [$status, $code]) {
            $this->insertOrder($reference, self::RECENT);
            $this->insertSync($reference, $status, $code);
        }
        $this->insertOrder(890000007, '2031-07-12 12:00:00+00');
        $this->insertSync(890000007, 'failed', 'item_missing');
        $this->insertOrder(890000008, self::RECENT, ['lifecycle_status' => 'cancelled']);
        $this->insertOrder(890000009, '2031-07-15 11:30:00+00');
    }

    private function insertSync(int $reference, string $status, ?string $errorCode): void
    {
        DB::table('quickbooks.order_syncs')->insert([
            'realm_id' => self::REALM,
            'reference' => $reference,
            'order_external_id' => $reference,
            'status' => $status,
            'last_error_code' => $errorCode,
            'attempts' => $status === 'pending' ? 0 : 1,
        ]);
    }

    private function recordRun(OrderSyncTrigger $trigger, string $status, string $requestedAt): string
    {
        $runId = (string) Str::uuid();
        $range = $trigger === OrderSyncTrigger::Range ? new DateRange(new DateTimeImmutable('2031-07-01'), new DateTimeImmutable('2031-07-02')) : null;
        $this->app->make(OrderSyncRunRepositoryInterface::class)->record(new RequestedOrderSyncRunDTO($runId, $trigger, false, $range, null, 1, new DateTimeImmutable($requestedAt)));
        DB::table('quickbooks.order_sync_runs')->where('id', $runId)->update(['status' => $status]);

        return $runId;
    }

    private function handle(): SyncJob
    {
        return $this->work(new SyncQuickBooksOrderCatchUpJob());
    }

    /**
     * @param Closure(QueuedOrderSyncDispatcher, OrderChunkRunDTO): void $dispatch
     */
    private function dispatchThrough(Closure $dispatch): void
    {
        $real = $this->app->make(QueuedOrderSyncDispatcher::class);
        $this->app->instance(OrderSyncDispatcherInterface::class, new readonly class ($real, $dispatch) implements OrderSyncDispatcherInterface {
            /**
             * @param Closure(QueuedOrderSyncDispatcher, OrderChunkRunDTO): void $dispatch
             */
            public function __construct(private QueuedOrderSyncDispatcher $real, private Closure $dispatch) {}

            #[Override]
            public function dispatchRange(OrderRangeRunDTO $run): void
            {
                $this->real->dispatchRange($run);
            }

            #[Override]
            public function dispatchChunk(OrderChunkRunDTO $run): void
            {
                ($this->dispatch)($this->real, $run);
            }
        });
    }

    private function chunkSyncsEverything(): void
    {
        $chunk = $this->createStub(SyncOrderChunkUseCase::class);
        $chunk->method('execute')->willReturnCallback(static fn(ApiKeyToken $token, OrderChunkRunDTO $run): OrderSyncResultsResult => OrderSyncResultsResult::inRequestOrder(
            $run->chunk->references,
            \array_map(self::synced(...), $run->chunk->references),
        ));
        $this->app->instance(SyncOrderChunkUseCase::class, $chunk);
    }

    /**
     * intentional: built in the DTO's own scope, as its public route to `synced` needs a fully posted order.
     */
    private static function synced(int $reference): OrderSyncResultDTO
    {
        $build = static fn(): OrderSyncResultDTO => new OrderSyncResultDTO($reference, SyncOutcome::Synced, DocType::Invoice, "A{$reference}", "qbo-{$reference}", null, null);

        return Closure::bind($build, null, OrderSyncResultDTO::class)();
    }

    /**
     * @return list<SyncQuickBooksOrderChunkJob>
     */
    private function chunkJobs(): array
    {
        return \array_values(Queue::pushed(SyncQuickBooksOrderChunkJob::class)->all());
    }

    /**
     * @return list<int>
     */
    private function queuedReferences(): array
    {
        return \array_merge(...\array_map(static fn(SyncQuickBooksOrderChunkJob $job): array => $job->run->chunk->references, $this->chunkJobs()));
    }

    /**
     * @return array{string, bool, int} the dispatched run's status, whether finished, open jobs
     */
    private function runState(): array
    {
        $run = $this->runRow($this->chunkJobs()[0]->run->chunk->runId);

        return [$run->status, $run->finished_at !== null, $run->open_jobs];
    }

    private function runRow(string $runId): stdClass
    {
        $run = DB::table('quickbooks.order_sync_runs')->where('id', $runId)->sole();
        self::assertInstanceOf(stdClass::class, $run);

        return $run;
    }

    /**
     * @return array<mixed> ids of the runs requested on this test's clock, oldest first
     */
    private function ownRunIds(): array
    {
        return DB::table('quickbooks.order_sync_runs')->where('requested_at', '>=', self::OWN_RUNS_FROM)->orderBy('requested_at')->pluck('id')->all();
    }

    /**
     * @return array<string, mixed> the logged entry's context
     */
    private function assertNothingRun(string $level, string $message, string $reason): array
    {
        self::assertSame([], $this->chunkJobs());
        self::assertSame([], $this->ownRunIds());

        return $this->assertLogged($level, $message, $reason);
    }

    /**
     * @return array<string, mixed>
     */
    private function assertLogged(string $level, string $message, string $reason): array
    {
        $entries = \array_values(\array_filter($this->logs, static fn(array $log): bool => $log[1] === $message));
        self::assertCount(1, $entries);
        self::assertSame([$level, $reason], [$entries[0][0], $entries[0][2]['reason'] ?? null]);

        return $entries[0][2];
    }

    private function connect(): void
    {
        $this->saveConnection();
        $this->app->make(QuickBooksAccessTokenCacheInterface::class)
            ->put(new ApiKeyToken('test-access-token'), CarbonImmutable::now()->addHour());
    }

    private function saveConnection(): void
    {
        $this->app->make(QuickBooksConnectionRepositoryInterface::class)->save(new QuickBooksConnection(
            refreshToken: new ApiKeyToken('test-refresh-token'),
            refreshTokenExpiresAt: CarbonImmutable::now()->addDays(100),
            refreshTokenHardExpiresAt: null,
        ));
    }
}

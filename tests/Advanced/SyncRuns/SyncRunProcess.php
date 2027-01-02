<?php

declare(strict_types=1);

namespace Tests\Advanced\SyncRuns;

use App\Application\QuickBooks\OrderSync\Services\OrderSyncAttemptService;
use App\Application\QuickBooks\OrderSync\Services\OrderSyncClaimService;
use App\Application\QuickBooks\OrderSync\Services\OrderSyncExistingDocumentService;
use App\Application\QuickBooks\OrderSync\Services\OrderSyncFloorService;
use App\Application\QuickBooks\OrderSync\Services\OrderSyncPostingService;
use App\Application\QuickBooks\OrderSync\Services\OrderSyncPreflightService;
use App\Application\QuickBooks\OrderSync\Services\OrderSyncPreparationService;
use App\Application\QuickBooks\OrderSync\Services\OrderSyncRecordService;
use App\Application\QuickBooks\OrderSync\Services\OrderSyncRecoveryService;
use App\Application\QuickBooks\OrderSync\Services\OrderSyncResolutionService;
use App\Application\QuickBooks\OrderSync\Services\OrderSyncRunService;
use App\Application\QuickBooks\OrderSync\UseCases\HandleOrderSyncRunFailureUseCase;
use App\Application\QuickBooks\OrderSync\UseCases\RequestOrderRangeSyncUseCase;
use App\Application\QuickBooks\OrderSync\UseCases\RunCatchUpOrderSyncUseCase;
use App\Application\QuickBooks\OrderSync\UseCases\RunOrderChunkUseCase;
use App\Application\QuickBooks\OrderSync\UseCases\RunOrderRangeSyncUseCase;
use App\Application\QuickBooks\OrderSync\UseCases\SyncOrderChunkUseCase;
use App\Application\QuickBooks\OrderSync\UseCases\SyncOrdersByReferenceUseCase;
use App\Application\QuickBooks\Services\QuickBooksTokenService;
use App\Infrastructure\QuickBooks\Dispatchers\QueuedOrderSyncDispatcher;
use Psr\Log\NullLogger;

/**
 * The real use cases and dispatcher, wired for one worker.
 */
final readonly class SyncRunProcess
{
    public QueuedOrderSyncDispatcher $dispatcher;

    private WorkerRunTable $runs;

    private QuickBooksTokenService $tokens;

    private OrderSyncPreflightService $preflight;

    private NullLogger $logger;

    public function __construct(
        private SyncRunStubs $stubs,
        private RunTable $table,
        RunWorker $worker,
        private ChunkFate $fate,
        private OrderTables $orders,
    ) {
        $store = new TokenStore($fate);
        $this->logger = new NullLogger();
        $this->runs = new WorkerRunTable($worker, $table);
        $this->dispatcher = new QueuedOrderSyncDispatcher($stubs->queues, $this->runs, 1);
        $this->tokens = new QuickBooksTokenService($stubs->oauth, $store, $store, $stubs->locks, $this->logger);
        $this->preflight = new OrderSyncPreflightService($this->tokens, $stubs->realm, $stubs->mappings);
    }

    public function requestOrders(): SyncOrdersByReferenceUseCase
    {
        return new SyncOrdersByReferenceUseCase($this->stubs->settings, $this->orders, $this->preflight, $this->tokens, $this->requests(), $this->logger);
    }

    public function requestRange(): RequestOrderRangeSyncUseCase
    {
        return new RequestOrderRangeSyncUseCase($this->stubs->settings, $this->preflight, $this->tokens, $this->orders, $this->requests(), $this->logger);
    }

    public function catchUp(): RunCatchUpOrderSyncUseCase
    {
        return new RunCatchUpOrderSyncUseCase(
            $this->stubs->settings,
            $this->table,
            $this->preflight,
            $this->tokens,
            $this->orders,
            $this->runs,
            $this->dispatcher,
            $this->logger,
        );
    }

    public function rangeJob(): RunOrderRangeSyncUseCase
    {
        return new RunOrderRangeSyncUseCase($this->orders, $this->dispatcher, $this->runs, $this->logger);
    }

    public function chunkJob(): RunOrderChunkUseCase
    {
        $floor = new OrderSyncFloorService($this->stubs->settings);

        return new RunOrderChunkUseCase($this->preflight, $this->tokens, $floor, $this->syncChunk($floor), $this->dispatcher, $this->runs, $this->logger);
    }

    public function failedHandler(): HandleOrderSyncRunFailureUseCase
    {
        return new HandleOrderSyncRunFailureUseCase($this->runs, $this->logger);
    }

    private function requests(): OrderSyncRunService
    {
        return new OrderSyncRunService($this->runs, $this->dispatcher);
    }

    private function syncChunk(OrderSyncFloorService $floor): SyncOrderChunkUseCase
    {
        $quickBooks = new ChunkQuickBooks($this->fate);
        $recovery = new OrderSyncRecoveryService($this->orders, $this->tokens, $this->logger);

        return new SyncOrderChunkUseCase(
            $this->stubs->settings,
            new OrderSyncClaimService($this->orders, $this->orders, $this->orders, $recovery),
            new OrderSyncAttemptService(
                $this->stubs->settings,
                $floor,
                new OrderSyncPreparationService(),
                new OrderSyncExistingDocumentService($quickBooks),
                new OrderSyncResolutionService($quickBooks, $this->stubs->mappings),
                new OrderSyncPostingService($quickBooks, $this->logger),
                new OrderSyncRecordService($this->orders, $this->logger),
                $recovery,
            ),
            $this->logger,
        );
    }
}

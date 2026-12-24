<?php

declare(strict_types=1);

namespace Tests\Advanced\OrderSync;

use App\Application\Contracts\QuickBooks\OrderSyncSettingsInterface;
use App\Application\QuickBooks\OrderSync\DTOs\OrderChunkRunDTO;
use App\Application\QuickBooks\OrderSync\Services\OrderSyncAttemptService;
use App\Application\QuickBooks\OrderSync\Services\OrderSyncClaimService;
use App\Application\QuickBooks\OrderSync\Services\OrderSyncExistingDocumentService;
use App\Application\QuickBooks\OrderSync\Services\OrderSyncFloorService;
use App\Application\QuickBooks\OrderSync\Services\OrderSyncPostingService;
use App\Application\QuickBooks\OrderSync\Services\OrderSyncPreparationService;
use App\Application\QuickBooks\OrderSync\Services\OrderSyncRecordService;
use App\Application\QuickBooks\OrderSync\Services\OrderSyncRecoveryService;
use App\Application\QuickBooks\OrderSync\Services\OrderSyncResolutionService;
use App\Application\QuickBooks\OrderSync\UseCases\SyncOrderChunkUseCase;
use App\Application\QuickBooks\Services\QuickBooksTokenService;
use App\Domain\Access\ValueObjects\ApiKeyToken;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\UnexpectedApiResultException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\QuickBooks\Exceptions\QuickBooksFaultException;
use App\Domain\Shared\ValueObjects\Deadline;
use Psr\Log\NullLogger;

/**
 * Plays steps against the real use case and services, over one QuickBooks, one sync table and two orders.
 */
final class OrderSyncHistory
{
    public readonly InMemoryQuickBooks $quickBooks;

    public readonly InMemoryOrderSyncTable $table;

    public readonly SourceOrders $orders;

    private readonly SimulatedClock $clock;

    /** @var list<SyncStep> */
    private array $upcoming = [];

    public function __construct(
        private readonly OrderSyncSettingsInterface $settings,
        private readonly QuickBooksTokenService $tokens,
    ) {
        $this->clock = new SimulatedClock();
        $this->quickBooks = new InMemoryQuickBooks($this->clock);
        $this->table = new InMemoryOrderSyncTable($this->clock);
        $this->orders = new SourceOrders();
    }

    /**
     * @param list<SyncStep> $steps
     */
    public function play(array $steps): void
    {
        $this->upcoming = $steps;
        while ($this->upcoming !== []) {
            $this->playNext(1);
        }
    }

    public function retryCleanly(): void
    {
        $this->clock->advance(InMemoryOrderSyncTable::LEASE_SECONDS);
        $this->quickBooks->restoreItems();
        $this->playStep(SyncStep::cleanForcedRun());
    }

    private function playNext(int $count): void
    {
        for (; $count > 0 && $this->upcoming !== []; --$count) {
            $this->playStep(\array_shift($this->upcoming));
        }
    }

    private function playStep(SyncStep $step): void
    {
        $run = $step->action->chunkRun($step->references);
        if ($run !== null) {
            $this->sync($run, $step);
        }

        $this->clock->advance($step->action->secondsPassed());
        foreach ($step->references as $reference) {
            if ($step->action === StepAction::CancelOrder) {
                $this->orders->cancel($reference);
            }
            if ($step->action === StepAction::SwitchItem) {
                $this->quickBooks->switchItem(SourceOrders::skuOf($reference));
            }
        }
    }

    private function sync(OrderChunkRunDTO $run, SyncStep $step): void
    {
        $worker = new SimulatedWorker($step, fn() => $this->playNext($step->interruptedBy));

        try {
            // intentional: no deadline of the caller's own, so only the lease can stop a run that takes too long.
            $this->useCase($worker)->execute(new ApiKeyToken('access-token'), $run, Deadline::at($this->clock->in(86_400)));
        } catch (WorkerDiedError|AuthenticationExpiredException|DatabaseOperationFailedException|QuickBooksFaultException|UnexpectedApiResultException) {
            return;
        }
    }

    private function useCase(SimulatedWorker $worker): SyncOrderChunkUseCase
    {
        $logger = new NullLogger();
        $database = new WorkerDatabase($worker, $this->table, $this->orders);
        $quickBooks = new WorkerQuickBooks($worker, $this->quickBooks, $this->clock);
        $recovery = new OrderSyncRecoveryService($database, $this->tokens, $logger);

        return new SyncOrderChunkUseCase(
            $this->settings,
            new OrderSyncClaimService($database, $database, $database, $recovery),
            new OrderSyncAttemptService(
                $this->settings,
                new OrderSyncFloorService($this->settings),
                new OrderSyncPreparationService(),
                new OrderSyncExistingDocumentService($quickBooks),
                new OrderSyncResolutionService($quickBooks, $database),
                new OrderSyncPostingService($quickBooks, $logger),
                new OrderSyncRecordService($database, $logger),
                $recovery,
            ),
            $logger,
        );
    }
}

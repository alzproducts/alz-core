<?php

declare(strict_types=1);

namespace App\Application\Inventory\UseCases;

use App\Application\Contracts\Operations\SkuChangeRepositoryInterface;
use App\Application\Inventory\DTOs\OverdueSkuChangeDTO;
use App\Application\Inventory\Enums\SkuChangeStatus;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\Notifications\Events\ManagerAlertEvent;
use DateTimeImmutable;
use Illuminate\Contracts\Events\Dispatcher;
use Psr\Log\LoggerInterface;

final readonly class AlertStuckSkuChangesUseCase
{
    // intentional: must stay well past UpdateSkuJob's 110 s timeout, or a rename still running is reported as stuck
    private const int TIME_LIMIT_SECONDS = 900;

    public function __construct(
        private SkuChangeRepositoryInterface $repository,
        private Dispatcher $eventDispatcher,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function execute(): void
    {
        $this->logger->info('Checking for stuck SKU changes');

        $startedBefore = new DateTimeImmutable(\sprintf('-%d seconds', self::TIME_LIMIT_SECONDS));
        $stuckChanges = $this->repository->findInProgressStartedBefore($startedBefore);

        foreach ($stuckChanges as $change) {
            // intentional: alert first, so a failed dispatch leaves the change for the next run instead of losing the alert
            $this->alertManager($change);
            $this->repository->transition($change->changeId, $change->status, SkuChangeStatus::Stuck);
        }

        $this->logger->info('Completed stuck SKU change check', ['stuck_count' => \count($stuckChanges)]);
    }

    private function alertManager(OverdueSkuChangeDTO $change): void
    {
        $this->eventDispatcher->dispatch(new ManagerAlertEvent(
            title: 'SKU Rename Did Not Finish',
            message: \sprintf(
                'The rename of %s to %s stopped part-way. Check that Linnworks and ShopWired hold the same SKU.',
                $change->oldSku,
                $change->newSku,
            ),
            firedAt: new DateTimeImmutable(),
            context: [
                'old_sku' => $change->oldSku,
                'new_sku' => $change->newSku,
                'last_known_step' => $change->status->value,
                'sku_change_id' => $change->changeId,
            ],
        ));
    }
}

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
    /** Well past UpdateSkuJob's 110 s timeout, so a change this old has no job left to finish it. */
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
        $stuckCount = 0;

        foreach ($this->repository->findInProgressStartedBefore($startedBefore) as $change) {
            if ($this->repository->transition($change->changeId, $change->status, SkuChangeStatus::Stuck)) {
                $this->alertManager($change);
                $stuckCount++;
            }
        }

        $this->logger->info('Completed stuck SKU change check', ['stuck_count' => $stuckCount]);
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

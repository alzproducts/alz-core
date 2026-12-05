<?php

declare(strict_types=1);

namespace App\Application\Linnworks\UseCases;

use App\Application\Contracts\Linnworks\InventoryClientInterface;
use App\Application\Contracts\Linnworks\StockItemRepositoryInterface;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Domain\Exceptions\Infrastructure\PartialPersistenceFailureException;
use App\Domain\ValueObjects\Guid;
use Psr\Log\LoggerInterface;

final readonly class SyncStockItemBatchUseCase
{
    public function __construct(
        private InventoryClientInterface $inventoryClient,
        private StockItemRepositoryInterface $stockItemRepository,
        private LoggerInterface $logger,
    ) {}

    /**
     * @param list<Guid> $stockItemIds
     *
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws ResourceNotFoundException
     * @throws PartialPersistenceFailureException
     */
    public function execute(array $stockItemIds): void
    {
        $this->logger->info('Syncing stock item batch', ['count' => \count($stockItemIds)]);

        $stockItems = $this->inventoryClient->getStockItemsFullByIds($stockItemIds);
        $saveResult = $this->stockItemRepository->saveMany($stockItems);

        if ($saveResult->hasFailures()) {
            throw new PartialPersistenceFailureException(
                succeeded: $saveResult->succeeded,
                failed: $saveResult->failed,
                failedReferences: $saveResult->failedReferences,
            );
        }

        $this->logger->debug('Stock items batch synced', [
            'count' => $saveResult->succeeded,
        ]);
    }
}

<?php

declare(strict_types=1);

namespace App\Application\Linnworks\UseCases;

use App\Application\Contracts\Linnworks\OrderDashboardsClientInterface;
use App\Application\Contracts\Linnworks\OrderRelationRepositoryInterface;
use App\Application\Linnworks\DTOs\LinnworksOrderRelationDTO;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use Psr\Log\LoggerInterface;

final readonly class SyncOrderRelationsUseCase
{
    public function __construct(
        private OrderDashboardsClientInterface $dashboardsClient,
        private OrderRelationRepositoryInterface $relationRepository,
        private BackfillLinnworksOrdersUseCase $refetchOrders,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws ResourceNotFoundException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    public function execute(): void
    {
        $this->logger->info('Starting Linnworks order relation sync');

        $relations = $this->dashboardsClient->getOrderRelations();

        // intentional: Linnworks always holds relations, so zero rows is a Linnworks-side fault; mirroring it would wipe the table.
        if ($relations === []) {
            $this->logger->warning('Linnworks order relation sync skipped: Linnworks returned no relations');

            return;
        }

        $this->applyRelations($relations);
    }

    /**
     * @param non-empty-list<LinnworksOrderRelationDTO> $relations
     *
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws ResourceNotFoundException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    private function applyRelations(array $relations): void
    {
        $deleted = $this->relationRepository->mirror($relations);

        // intentional: a merge cancels the original without changing anything the order syncs filter on, so only a refetch by id sees it.
        $refetched = $this->refetchOrders->execute($this->relationRepository->uncancelledMergeChildOrderIds());

        $this->logger->info('Linnworks order relation sync completed', [
            'fetched' => \count($relations),
            'deleted' => $deleted,
            'merge_children_saved' => $refetched->saved,
            'merge_children_failed' => $refetched->failed,
        ]);
    }
}

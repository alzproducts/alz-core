<?php

declare(strict_types=1);

namespace App\Application\Linnworks\UseCases;

use App\Application\Contracts\Linnworks\OrderDashboardsClientInterface;
use App\Application\Contracts\Linnworks\OrderRelationRepositoryInterface;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use Psr\Log\LoggerInterface;

/**
 * Mirror every Linnworks order relation into the local store: upsert all, delete the ones Linnworks dropped.
 */
final readonly class SyncOrderRelationsUseCase
{
    public function __construct(
        private OrderDashboardsClientInterface $dashboardsClient,
        private OrderRelationRepositoryInterface $relationRepository,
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

        $deleted = $this->relationRepository->mirror($relations);

        $this->logger->info('Linnworks order relation sync completed', [
            'fetched' => \count($relations),
            'deleted' => $deleted,
        ]);
    }
}

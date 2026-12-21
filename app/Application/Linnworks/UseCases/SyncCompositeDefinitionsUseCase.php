<?php

declare(strict_types=1);

namespace App\Application\Linnworks\UseCases;

use App\Application\Contracts\Linnworks\CompositeDefinitionRepositoryInterface;
use App\Application\Contracts\Linnworks\StockDashboardsClientInterface;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use Psr\Log\LoggerInterface;

final readonly class SyncCompositeDefinitionsUseCase
{
    public function __construct(
        private StockDashboardsClientInterface $stockDashboardsClient,
        private CompositeDefinitionRepositoryInterface $definitionRepository,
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
        $this->logger->info('Starting Linnworks composite definition sync');

        $definitions = $this->stockDashboardsClient->getCompositeDefinitions();

        // intentional: Linnworks always holds composites, so zero rows is a Linnworks-side fault; mirroring it would wipe the table.
        if ($definitions === []) {
            $this->logger->warning('Linnworks composite definition sync skipped: Linnworks returned no definitions');

            return;
        }

        $deleted = $this->definitionRepository->mirror($definitions);

        $this->logger->info('Linnworks composite definition sync completed', [
            'fetched' => \count($definitions),
            'deleted' => $deleted,
        ]);
    }
}

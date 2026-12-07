<?php

declare(strict_types=1);

namespace App\Application\Shopwired\UseCases;

use App\Application\Contracts\Shopwired\ProductClientInterface;
use App\Application\Contracts\Shopwired\ProductRepositoryInterface;
use App\Application\Shopwired\Results\ReconcileResult;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotAvailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use Psr\Log\LoggerInterface;

final readonly class ReconcileProductsUseCase
{
    public function __construct(
        private ProductClientInterface $productClient,
        private ProductRepositoryInterface $productRepository,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws AuthenticationExpiredException
     * @throws DatabaseOperationFailedException
     * @throws InvalidApiRequestException
     * @throws ResourceNotAvailableException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     * @throws DuplicateRecordException
     */
    public function execute(): ReconcileResult
    {
        $this->logger->info('Starting product reconciliation from ShopWired');

        $apiProductIds = $this->productClient->getAllProductIds();

        $localProductIds = $this->productRepository->getAllExternalIds();

        if ($apiProductIds === [] && $localProductIds !== []) {
            $this->logger->warning('Product reconciliation aborted: API returned 0 products but local DB has products', [
                'local_count' => \count($localProductIds),
                'action' => 'Skipping deletion to prevent data loss - investigate API response',
            ]);

            return ReconcileResult::skipped(localCount: \count($localProductIds));
        }

        $orphanedIds = \array_values(\array_diff($localProductIds, $apiProductIds));

        if ($orphanedIds === []) {
            $this->logger->info('Product reconciliation completed: no orphans found', [
                'api_count' => \count($apiProductIds),
                'local_count' => \count($localProductIds),
            ]);

            return ReconcileResult::noOrphans(
                apiCount: \count($apiProductIds),
                localCount: \count($localProductIds),
            );
        }

        /** @var int<0, max> $deletedCount */
        $deletedCount = $this->productRepository->deleteByExternalIds($orphanedIds);

        $this->logger->info('Product reconciliation completed: removed orphans', [
            'api_count' => \count($apiProductIds),
            'local_count' => \count($localProductIds),
            'orphans_found' => \count($orphanedIds),
            'orphans_deleted' => $deletedCount,
            'orphan_ids' => $orphanedIds,
        ]);

        return new ReconcileResult(
            apiCount: \count($apiProductIds),
            localCount: \count($localProductIds),
            orphansFound: \count($orphanedIds),
            orphansDeleted: $deletedCount,
            orphanIds: $orphanedIds,
        );
    }
}

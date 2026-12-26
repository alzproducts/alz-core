<?php

declare(strict_types=1);

namespace App\Application\Catalog\UseCases;

use App\Application\Contracts\Catalog\CatalogSyncDispatcherInterface;
use App\Application\Contracts\Catalog\ProductImageHealthRepositoryInterface;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use Psr\Log\LoggerInterface;

/**
 * Queues a health check for every live image, spread evenly over a few hours.
 */
final readonly class AuditImageHealthUseCase
{
    public const int SPREAD_SECONDS = 4 * 3600;

    public function __construct(
        private ProductImageHealthRepositoryInterface $images,
        private CatalogSyncDispatcherInterface $dispatcher,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function execute(): void
    {
        $this->logger->info('Checking the health of live product images');

        $imageIds = $this->images->liveImageIds();
        $count = \count($imageIds);

        foreach ($imageIds as $index => $imageId) {
            $this->dispatcher->dispatchImageHealthCheck($imageId, delaySeconds: \intdiv($index * self::SPREAD_SECONDS, $count));
        }

        $this->logger->info('Product image health checks queued', ['queued' => $count]);
    }
}

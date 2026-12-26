<?php

declare(strict_types=1);

namespace App\Application\Catalog\UseCases;

use App\Application\Contracts\Catalog\OrphanedProductImageRepositoryInterface;
use App\Application\Contracts\Catalog\ProductImageMasterStorageInterface;
use App\Application\Contracts\Catalog\ProductImageShopCopyStorageInterface;
use App\Application\Contracts\DatabaseGatewayInterface;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\Exceptions\Infrastructure\StorageOperationFailedException;
use App\Domain\ValueObjects\Uuid;
use DateTimeImmutable;
use Psr\Log\LoggerInterface;

/**
 * Deletes an orphaned image's files and then its record, so a run that stops in between can be repeated.
 */
final readonly class DeleteOrphanedImageUseCase
{
    public function __construct(
        private OrphanedProductImageRepositoryInterface $images,
        private ProductImageMasterStorageInterface $masters,
        private ProductImageShopCopyStorageInterface $shopCopies,
        private DatabaseGatewayInterface $database,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws StorageOperationFailedException When storage refuses a delete; the record stays
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function execute(Uuid $imageId, DateTimeImmutable $now): void
    {
        $this->logger->info('Deleting orphaned product image');

        $deleted = $this->database->transact(function () use ($imageId, $now): bool {
            // intentional: locked until the record is gone, so a product sync cannot link the image while its files are deleted.
            if (! $this->images->lockForCleanup($imageId, $now->modify('-' . CleanupOrphanedImagesUseCase::UNUSED_FOR), $now)) {
                return false;
            }

            $this->masters->deleteAll($imageId);
            $this->shopCopies->delete($imageId);
            $this->images->delete($imageId);

            return true;
        });

        $this->logger->info($deleted ? 'Orphaned product image deleted' : 'Product image is not due for clean-up any more');
    }
}

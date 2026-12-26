<?php

declare(strict_types=1);

namespace App\Application\Catalog\UseCases;

use App\Application\Catalog\DTOs\ProductImageWithoutMasterDTO;
use App\Application\Contracts\Catalog\CatalogSyncDispatcherInterface;
use App\Application\Contracts\Catalog\ProductImageImportRepositoryInterface;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use Psr\Log\LoggerInterface;

/**
 * Queues an import for every ShopWired image without a master, so a run after a stopped one continues from there.
 */
final readonly class ImportMissingMastersUseCase
{
    public const int DOWNLOADS_PER_SECOND = 2;

    public function __construct(
        private ProductImageImportRepositoryInterface $images,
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
        $this->logger->info('Importing product images that have no master');

        $images = $this->images->withoutMaster();

        foreach ($images as $index => $image) {
            // intentional: spread out, because the download limit alone would make every waiting job retry each few seconds.
            $this->dispatcher->dispatchImageImport($image->imageId, delaySeconds: \intdiv($index, self::DOWNLOADS_PER_SECOND));
        }

        $failed = \count(\array_filter($images, static fn(ProductImageWithoutMasterDTO $image): bool => $image->failureReason !== null));

        $this->logger->info('Product image imports queued', [
            'imported' => $this->images->importedCount(),
            'waiting' => \count($images) - $failed,
            'failed' => $failed,
        ]);
    }
}

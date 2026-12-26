<?php

declare(strict_types=1);

namespace App\Application\Catalog\UseCases;

use App\Application\Catalog\Commands\CreateProductImageMasterCommand;
use App\Application\Catalog\Commands\UploadProductImageCommand;
use App\Application\Catalog\Enums\ProductImageMasterSource;
use App\Application\Catalog\Results\ProductImageResult;
use App\Application\Contracts\Catalog\ProductImageQueryRepositoryInterface;
use App\Application\Contracts\Catalog\ProductImageRepositoryInterface;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\Exceptions\Infrastructure\StorageOperationFailedException;
use App\Domain\Exceptions\ValidationFailedException;
use App\Domain\ValueObjects\Uuid;
use Psr\Log\LoggerInterface;

/**
 * Keeps a file from staff as an image's newest master. Queued jobs take it to the shop.
 */
final readonly class UploadProductImageUseCase
{
    public function __construct(
        private ProductImageQueryRepositoryInterface $images,
        private ProductImageRepositoryInterface $records,
        private CreateMasterUseCase $createMaster,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws RecordNotFoundException When there is no such product, or the image to replace is not on it
     * @throws ValidationFailedException When the file is too big, not a JPEG or PNG, or does not decode
     * @throws StorageOperationFailedException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function execute(UploadProductImageCommand $command): ProductImageResult
    {
        $this->logger->info('Uploading product image', ['product_id' => $command->productId->value, 'replaces_image_id' => $command->replacesImageId?->value]);
        // intentional: checked before the file is stored, because a stored master cannot be deleted for two years.
        $imageId = $this->imageToUpload($command);

        $this->createMaster->execute(new CreateProductImageMasterCommand(
            imageId: $imageId,
            productId: $command->productId,
            contents: $command->contents,
            source: ProductImageMasterSource::Uploaded,
            altText: $command->altText,
        ));

        $image = $this->images->image($imageId, $command->productId);
        $this->logger->info('Product image uploaded', ['image_id' => $imageId->value]);

        return $image;
    }

    /**
     * @throws RecordNotFoundException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function imageToUpload(UploadProductImageCommand $command): Uuid
    {
        if ($command->replacesImageId !== null) {
            return $this->images->image($command->replacesImageId, $command->productId)->imageId;
        }

        $this->images->requireProduct($command->productId);

        return $this->records->newId();
    }
}

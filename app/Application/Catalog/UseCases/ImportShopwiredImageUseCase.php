<?php

declare(strict_types=1);

namespace App\Application\Catalog\UseCases;

use App\Application\Catalog\Commands\CreateProductImageMasterCommand;
use App\Application\Catalog\DTOs\ProductImageToImportDTO;
use App\Application\Catalog\Enums\ProductImageMasterSource;
use App\Application\Contracts\Catalog\ProductImageImportRepositoryInterface;
use App\Application\Contracts\Shopwired\ProductImageClientInterface;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Api\ResourceNotAvailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\Exceptions\Infrastructure\StorageOperationFailedException;
use App\Domain\Exceptions\ValidationFailedException;
use App\Domain\ValueObjects\Uuid;
use Psr\Log\LoggerInterface;

/**
 * Keeps ShopWired's own file as the first master of an image that has none.
 */
final readonly class ImportShopwiredImageUseCase
{
    public function __construct(
        private ProductImageImportRepositoryInterface $images,
        private ProductImageClientInterface $shopwired,
        private CreateMasterUseCase $createMaster,
        private LoggerInterface $logger,
    ) {}

    /**
     * An image that ShopWired no longer serves, or that is unusable, gets the reason saved on its record.
     *
     * @throws RecordNotFoundException When the image's record is gone
     * @throws StorageOperationFailedException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function execute(Uuid $imageId): void
    {
        $this->logger->info('Importing product image from ShopWired', ['image_id' => $imageId->value]);

        $image = $this->images->toImport($imageId);

        if ($image === null) {
            $this->logger->info('Product image has nothing to import');

            return;
        }

        $failure = $this->import($imageId, $image);

        if ($failure !== null) {
            $this->images->recordFailure($imageId, $failure);
        }

        $this->logger->info('Product image import finished', ['failure' => $failure]);
    }

    /**
     * @return string|null Why the image cannot be imported, null when it was
     *
     * @throws RecordNotFoundException
     * @throws StorageOperationFailedException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function import(Uuid $imageId, ProductImageToImportDTO $image): ?string
    {
        try {
            $this->createMaster->execute(new CreateProductImageMasterCommand(
                imageId: $imageId,
                productId: $image->productId,
                contents: $this->shopwired->download($image->image),
                source: ProductImageMasterSource::Imported,
            ));

            return null;
        } catch (ResourceNotAvailableException) {
            return 'ShopWired has no file for this image.';
        } catch (InvalidApiResponseException $e) {
            return $e->detail;
        } catch (ValidationFailedException $e) {
            return $e->reason;
        }
    }
}

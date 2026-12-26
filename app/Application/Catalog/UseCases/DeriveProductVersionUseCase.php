<?php

declare(strict_types=1);

namespace App\Application\Catalog\UseCases;

use App\Application\Catalog\Commands\RecordProductImageShopCopyCommand;
use App\Application\Catalog\DTOs\ProductImageMasterDTO;
use App\Application\Catalog\DTOs\ProductImageShopCopyDTO;
use App\Application\Contracts\Catalog\ProductImageFileInspectorInterface;
use App\Application\Contracts\Catalog\ProductImageMasterStorageInterface;
use App\Application\Contracts\Catalog\ProductImageRepositoryInterface;
use App\Application\Contracts\Catalog\ProductImageShopCopyMakerInterface;
use App\Application\Contracts\Catalog\ProductImageShopCopyStorageInterface;
use App\Domain\Catalog\Product\Events\ProductVersionDerivedEvent;
use App\Domain\Catalog\Product\ValueObjects\ImageOutputSettings;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\Exceptions\Infrastructure\StorageOperationFailedException;
use App\Domain\Exceptions\ValidationFailedException;
use App\Domain\ValueObjects\Uuid;
use Illuminate\Contracts\Events\Dispatcher;
use Psr\Log\LoggerInterface;

/**
 * Makes an image's shop copy from its current master. Two runs for one image must not overlap.
 */
final readonly class DeriveProductVersionUseCase
{
    public function __construct(
        private ProductImageRepositoryInterface $images,
        private ProductImageMasterStorageInterface $masters,
        private ProductImageFileInspectorInterface $inspector,
        private ProductImageShopCopyMakerInterface $maker,
        private ProductImageShopCopyStorageInterface $shopCopies,
        private Dispatcher $events,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws RecordNotFoundException When the image has no master
     * @throws ValidationFailedException When no shop copy can be made from the master; the reason is saved on the image's record
     * @throws StorageOperationFailedException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function execute(Uuid $imageId): void
    {
        $this->logger->info('Making product image shop copy', ['image_id' => $imageId->value]);

        $settings = ImageOutputSettings::current();
        $master = $this->images->currentMaster($imageId);
        $copy = $this->makeCopy($imageId, $master, $settings);
        $this->save($imageId, $copy, $settings, $master);

        $this->events->dispatch(new ProductVersionDerivedEvent($imageId));

        $this->logger->info('Product image shop copy made', [
            'master_version' => $master->version,
            'settings_version' => $settings->version,
            'width' => $copy->width,
            'height' => $copy->height,
            'file_size' => $copy->fileSize(),
        ]);
    }

    /**
     * @throws ValidationFailedException
     * @throws StorageOperationFailedException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function makeCopy(Uuid $imageId, ProductImageMasterDTO $master, ImageOutputSettings $settings): ProductImageShopCopyDTO
    {
        $contents = $this->masters->read($master->storageKey);

        try {
            // intentional: the maker would fill the missing part of a damaged file with grey and report success.
            $this->inspector->inspect($contents);

            return $this->maker->make($contents, $settings);
        } catch (ValidationFailedException $e) {
            $this->images->recordShopCopyFailure($imageId, $e->reason);

            throw $e;
        }
    }

    /**
     * @throws RecordNotFoundException
     * @throws StorageOperationFailedException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function save(Uuid $imageId, ProductImageShopCopyDTO $copy, ImageOutputSettings $settings, ProductImageMasterDTO $master): void
    {
        $this->images->recordShopCopy(new RecordProductImageShopCopyCommand(
            imageId: $imageId,
            storageKey: $this->shopCopies->store($imageId, $copy->contents),
            width: $copy->width,
            height: $copy->height,
            fileSize: $copy->fileSize(),
            settingsVersion: $settings->version,
            masterVersion: $master->version,
        ));
    }
}

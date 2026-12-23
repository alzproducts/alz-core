<?php

declare(strict_types=1);

namespace App\Application\Catalog\UseCases;

use App\Application\Catalog\Commands\AddProductImageMasterCommand;
use App\Application\Catalog\Commands\CreateProductImageMasterCommand;
use App\Application\Catalog\DTOs\ProductImageFileDetailsDTO;
use App\Application\Catalog\DTOs\StoredProductImageMasterDTO;
use App\Application\Contracts\Catalog\ProductImageFileInspectorInterface;
use App\Application\Contracts\Catalog\ProductImageMasterStorageInterface;
use App\Application\Contracts\Catalog\ProductImageRepositoryInterface;
use App\Application\Contracts\DatabaseGatewayInterface;
use App\Domain\Catalog\Product\Events\MasterCreatedEvent;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\Exceptions\Infrastructure\StorageOperationFailedException;
use App\Domain\Exceptions\ValidationFailedException;
use Illuminate\Contracts\Events\Dispatcher;
use Psr\Log\LoggerInterface;

final readonly class CreateMasterUseCase
{
    private const int MAX_FILE_BYTES = 20_000_000;

    public function __construct(
        private ProductImageFileInspectorInterface $inspector,
        private ProductImageMasterStorageInterface $storage,
        private ProductImageRepositoryInterface $images,
        private DatabaseGatewayInterface $database,
        private Dispatcher $events,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws ValidationFailedException When the file is too big, not a JPEG or PNG, or does not decode
     * @throws StorageOperationFailedException
     * @throws RecordNotFoundException When the image belongs to another product
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function execute(CreateProductImageMasterCommand $command): void
    {
        $this->logger->info('Creating product image master', [
            'image_id' => $command->imageId->value,
            'product_id' => $command->productId->value,
            'source' => $command->source->value,
        ]);

        self::refuseOversized($command->contents);
        $file = $this->inspector->inspect($command->contents);
        $stored = $this->storage->store($command->imageId, $file->format, $command->contents);
        $version = $this->record($command, $file, $stored);

        $this->events->dispatch(new MasterCreatedEvent($command->imageId));

        $this->logger->info('Product image master created', [
            'version' => $version,
            'storage_key' => $stored->storageKey,
        ]);
    }

    /**
     * @throws ValidationFailedException
     */
    private static function refuseOversized(string $contents): void
    {
        $fileSize = \mb_strlen($contents, '8bit');

        if ($fileSize > self::MAX_FILE_BYTES) {
            throw new ValidationFailedException('The image is over 20 MB.', ['file_size' => $fileSize]);
        }
    }

    /**
     * @throws RecordNotFoundException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function record(CreateProductImageMasterCommand $command, ProductImageFileDetailsDTO $file, StoredProductImageMasterDTO $stored): int
    {
        return $this->database->transact(function () use ($command, $file, $stored): int {
            $this->images->lockOrCreate($command->imageId, $command->productId);
            $version = $this->images->nextMasterVersion($command->imageId);

            $this->images->addMaster(new AddProductImageMasterCommand(
                id: $stored->masterId,
                imageId: $command->imageId,
                version: $version,
                storageKey: $stored->storageKey,
                width: $file->width,
                height: $file->height,
                fileSize: $file->fileSize,
                format: $file->format,
                source: $command->source,
            ));

            return $version;
        });
    }
}

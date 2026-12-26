<?php

declare(strict_types=1);

namespace App\Application\Contracts\Catalog;

use App\Application\Catalog\DTOs\ProductImageToImportDTO;
use App\Application\Catalog\DTOs\ProductImageWithoutMasterDTO;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\Uuid;

interface ProductImageImportRepositoryInterface
{
    /**
     * Every image that its product still lists, that has no master and that was not removed, oldest record first.
     *
     * @return list<ProductImageWithoutMasterDTO>
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function withoutMaster(): array;

    /**
     * How many images have an imported master, whether or not a staff upload took over from it.
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function importedCount(): int;

    /**
     * @return ProductImageToImportDTO|null Null when the image already has a master, was removed, or is not in ShopWired
     *
     * @throws RecordNotFoundException When the image's record is gone
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function toImport(Uuid $imageId): ?ProductImageToImportDTO;

    /**
     * Marks the image as failed now, until it gets a master. An image that already has one is left as it is.
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function recordFailure(Uuid $imageId, string $reason): void;
}

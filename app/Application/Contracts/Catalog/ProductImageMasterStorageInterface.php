<?php

declare(strict_types=1);

namespace App\Application\Contracts\Catalog;

use App\Application\Catalog\DTOs\StoredProductImageMasterDTO;
use App\Application\Catalog\Enums\ProductImageMasterFormat;
use App\Domain\Exceptions\Infrastructure\StorageOperationFailedException;
use App\Domain\ValueObjects\Uuid;

interface ProductImageMasterStorageInterface
{
    /**
     * Writes the bytes unchanged under a key that is new on every call, and never overwrites a stored file.
     *
     * @throws StorageOperationFailedException
     */
    public function store(Uuid $imageId, ProductImageMasterFormat $format, string $contents): StoredProductImageMasterDTO;

    /**
     * @return string The master file's exact bytes
     *
     * @throws StorageOperationFailedException
     */
    public function read(string $storageKey): string;

    /**
     * Deletes every master file of the image, those that were never recorded included.
     *
     * @throws StorageOperationFailedException When a file cannot be deleted; others may be gone already
     */
    public function deleteAll(Uuid $imageId): void;
}

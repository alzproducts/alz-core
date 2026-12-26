<?php

declare(strict_types=1);

namespace App\Application\Contracts\Catalog;

use App\Domain\Exceptions\Infrastructure\StorageOperationFailedException;
use App\Domain\ValueObjects\Uuid;

interface ProductImageShopCopyStorageInterface
{
    /**
     * Overwrites the image's earlier shop copy.
     *
     * @return string The storage key
     *
     * @throws StorageOperationFailedException
     */
    public function store(Uuid $imageId, string $contents): string;
}

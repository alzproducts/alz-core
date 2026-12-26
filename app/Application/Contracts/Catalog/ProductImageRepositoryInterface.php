<?php

declare(strict_types=1);

namespace App\Application\Contracts\Catalog;

use App\Application\Catalog\Commands\AddProductImageMasterCommand;
use App\Domain\Catalog\Product\ValueObjects\ProductImage;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\IntId;
use App\Domain\ValueObjects\Uuid;

interface ProductImageRepositoryInterface
{
    /**
     * Keeps a record for every image ShopWired lists on the product. Records of images no longer listed stay as they are.
     *
     * @param list<ProductImage> $images
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function recordAssociated(IntId $productId, array $images): void;

    /**
     * The version to build the next master's storage key from. It is not reserved: addMaster() refuses a version taken meanwhile.
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function nextMasterVersion(Uuid $imageId): int;

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException When the image already has this version
     * @throws ExternalServiceUnavailableException
     */
    public function addMaster(AddProductImageMasterCommand $command): void;
}

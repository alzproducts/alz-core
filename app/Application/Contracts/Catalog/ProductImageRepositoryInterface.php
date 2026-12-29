<?php

declare(strict_types=1);

namespace App\Application\Contracts\Catalog;

use App\Application\Catalog\Commands\AddProductImageMasterCommand;
use App\Application\Catalog\Commands\RecordProductImageShopCopyCommand;
use App\Application\Catalog\DTOs\ProductImageMasterDTO;
use App\Domain\Catalog\Product\ValueObjects\ProductImage;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\ValueObjects\IntId;
use App\Domain\ValueObjects\Uuid;

interface ProductImageRepositoryInterface
{
    /**
     * Keeps a record for every image ShopWired lists on the product, except those already replaced or removed. Records of images no longer listed stay as they are.
     *
     * @param list<ProductImage> $images
     *
     * @throws DatabaseExceptionInterface
     */
    public function recordAssociated(IntId $productId, array $images): void;

    /**
     * An ID for an image that has no record yet.
     */
    public function newId(): Uuid;

    /**
     * Creates the image's record if it is new, then locks it until the caller's transaction ends.
     *
     * @throws RecordNotFoundException When the record belongs to another product, or the image was removed
     * @throws DatabaseExceptionInterface
     */
    public function lockOrCreate(Uuid $imageId, IntId $productId): void;

    /**
     * Locks the image's record until the caller's transaction ends.
     *
     * @throws RecordNotFoundException When the record is gone or belongs to another product, or the image was removed
     * @throws DatabaseExceptionInterface
     */
    public function lock(Uuid $imageId, IntId $productId): void;

    /**
     * Only reserved while the caller holds the record's lock: otherwise addMaster() refuses a version taken meanwhile.
     *
     * @throws DatabaseExceptionInterface
     */
    public function nextMasterVersion(Uuid $imageId): int;

    /**
     * @throws DatabaseExceptionInterface
     */
    public function addMaster(AddProductImageMasterCommand $command): void;

    /**
     * @throws RecordNotFoundException When the image has no master
     * @throws DatabaseExceptionInterface
     */
    public function currentMaster(Uuid $imageId): ProductImageMasterDTO;

    /**
     * @throws RecordNotFoundException When the image's record is gone
     * @throws DatabaseExceptionInterface
     */
    public function recordShopCopy(RecordProductImageShopCopyCommand $command): void;

    /**
     * Marks the image as failed until it gets a new master.
     *
     * @throws DatabaseExceptionInterface
     */
    public function recordShopCopyFailure(Uuid $imageId, string $reason): void;
}

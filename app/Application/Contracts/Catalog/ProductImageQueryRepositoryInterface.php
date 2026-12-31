<?php

declare(strict_types=1);

namespace App\Application\Contracts\Catalog;

use App\Application\Catalog\Results\ProductImageResult;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\ValueObjects\IntId;
use App\Domain\ValueObjects\Uuid;

interface ProductImageQueryRepositoryInterface
{
    /**
     * @throws RecordNotFoundException When there is no such product
     * @throws DatabaseExceptionInterface
     */
    public function requireProduct(IntId $productId): void;

    /**
     * The product's images in shop order, then those that are new to the shop. Leaves out removed images and those that were deleted in ShopWired.
     *
     * @return list<ProductImageResult>
     *
     * @throws RecordNotFoundException When there is no such product
     * @throws DatabaseExceptionInterface
     */
    public function imagesOf(IntId $productId): array;

    /**
     * @throws RecordNotFoundException When the image was removed, belongs to another product or never existed
     * @throws DatabaseExceptionInterface
     */
    public function image(Uuid $imageId, IntId $productId): ProductImageResult;
}

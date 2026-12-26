<?php

declare(strict_types=1);

namespace App\Application\Catalog\Services;

use App\Application\Contracts\Catalog\ProductImageUploadRepositoryInterface;
use App\Domain\Catalog\Product\Exceptions\ProductImageInUseException;
use App\Domain\Catalog\Product\Resolvers\VariationImageResolver;
use App\Domain\Catalog\Product\ValueObjects\Product;
use App\Domain\Catalog\Product\ValueObjects\ProductImage;
use App\Domain\Catalog\Product\ValueObjects\ProductImageLayout;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\IntId;

/**
 * Reads which picture each variation shows from a product that ShopWired just returned.
 */
final readonly class ProductImageUsageService
{
    public function __construct(
        private ProductImageUploadRepositoryInterface $uploads,
    ) {}

    /**
     * @param Product $product As ShopWired returned it, which can still list deleted images
     * @param list<int> $shopwiredIds The images to delete
     *
     * @return array<int, int> Variation ID => image ID
     *
     * @throws ProductImageInUseException When a variation shows an image that is to be deleted
     * @throws ExternalServiceUnavailableException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    public function picturesOfVariations(Product $product, array $shopwiredIds): array
    {
        $variations = $product->variations ?? [];
        $gone = \array_diff($this->uploads->deletedShopwiredImageIds(IntId::from($product->id)), $shopwiredIds);
        $present = \array_values(\array_filter($product->images, static fn(ProductImage $image): bool => ! \in_array($image->id, $gone, true)));

        $users = new VariationImageResolver()->variationsShowing($shopwiredIds, $variations, $present);
        if ($users !== []) {
            throw ProductImageInUseException::by($users);
        }

        return ProductImageLayout::fromListing($present, $variations)->variationImageIds;
    }
}

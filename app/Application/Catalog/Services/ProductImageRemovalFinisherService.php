<?php

declare(strict_types=1);

namespace App\Application\Catalog\Services;

use App\Application\Catalog\DTOs\ProductImageRemovalDTO;
use App\Application\Contracts\Catalog\ProductImageRemovalRepositoryInterface;
use App\Application\Contracts\Catalog\ProductImageUploadRepositoryInterface;
use App\Application\Contracts\Shopwired\ProductClientInterface;
use App\Application\Contracts\Shopwired\ProductImageClientInterface;
use App\Domain\Catalog\Product\ValueObjects\ProductImage;
use App\Domain\Catalog\Product\ValueObjects\ProductImageLayout;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotAvailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\IntId;

/**
 * Deletes a removed image from ShopWired and points each variation back to the picture it showed. Every step can be repeated.
 * Puts the image back on the product's list when ShopWired refuses to delete it.
 */
final readonly class ProductImageRemovalFinisherService
{
    public function __construct(
        private ProductImageRemovalRepositoryInterface $removals,
        private ProductImageUploadRepositoryInterface $uploads,
        private ProductClientInterface $products,
        private ProductImageClientInterface $images,
    ) {}

    /**
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotAvailableException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    public function finish(ProductImageRemovalDTO $removal): void
    {
        $this->delete($removal);

        if ($removal->shopwiredImageIds !== [] && $removal->variationImageIds !== []) {
            $this->relinkVariations($removal);
        }

        $this->removals->recordFinished($removal->imageId);
    }

    /**
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    private function delete(ProductImageRemovalDTO $removal): void
    {
        foreach ($removal->shopwiredImageIds as $index => $shopwiredImageId) {
            try {
                $this->images->delete($removal->productId, $shopwiredImageId);
            } catch (InvalidApiRequestException $e) {
                if ($index === 0) {
                    $this->removals->putBack($removal->imageId, $e->detail);
                }

                throw $e;
            }
        }
    }

    /**
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotAvailableException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    private function relinkVariations(ProductImageRemovalDTO $removal): void
    {
        $product = $this->products->getProductById($removal->productId->value);
        $gone = [...$this->uploads->deletedShopwiredImageIds($removal->productId), ...$removal->shopwiredImageIds];
        $present = \array_values(\array_filter($product->images, static fn(ProductImage $image): bool => ! \in_array($image->id, $gone, true)));

        // intentional: a layout without images, because the rest keep their order when one goes.
        $relinks = new ProductImageLayout([], $removal->variationImageIds)->variationsToRelink($present, $product->variations ?? []);
        foreach ($relinks as $variationId => $position) {
            $this->images->linkVariation($removal->productId, IntId::from($variationId), $position);
        }
    }
}

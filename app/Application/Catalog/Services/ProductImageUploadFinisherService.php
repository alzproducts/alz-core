<?php

declare(strict_types=1);

namespace App\Application\Catalog\Services;

use App\Application\Catalog\DTOs\ProductImageUploadDTO;
use App\Application\Contracts\Catalog\ProductImageUploadRepositoryInterface;
use App\Application\Contracts\Shopwired\ProductClientInterface;
use App\Application\Contracts\Shopwired\ProductImageClientInterface;
use App\Domain\Catalog\Product\Events\ImageUploadedToShopwiredEvent;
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
use Illuminate\Contracts\Events\Dispatcher;

/**
 * Takes an added image to its place: removes the one it replaces and puts the product's order and variation pictures back. Every step can be repeated.
 */
final readonly class ProductImageUploadFinisherService
{
    private const int UNLISTED_RETRY_SECONDS = 30;

    public function __construct(
        private ProductImageUploadRepositoryInterface $uploads,
        private ProductClientInterface $products,
        private ProductImageClientInterface $images,
        private Dispatcher $events,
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
    public function finish(ProductImageUploadDTO $upload): void
    {
        if ($upload->replacedImageId !== null) {
            $this->images->delete($upload->productId, $upload->replacedImageId);
        }

        if ($upload->layout !== null) {
            $this->place($upload);
            $this->restore($upload, $upload->layout);
        }

        $this->uploads->recordLive($upload);
        $this->events->dispatch(new ImageUploadedToShopwiredEvent($upload->imageId));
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
    private function place(ProductImageUploadDTO $upload): void
    {
        try {
            $this->images->update($upload->productId, $upload->image);
        } catch (ResourceNotAvailableException $e) {
            if (self::lists($this->products->getProductById($upload->productId->value)->images, $upload->image)) {
                throw $e;
            }

            $this->uploads->forget($upload->imageId);

            throw new InvalidApiRequestException('Shopwired', 'The uploaded image is no longer in ShopWired', $e);
        }
    }

    /** @param list<ProductImage> $listed */
    private static function lists(array $listed, ProductImage $wanted): bool
    {
        return \array_any($listed, static fn(ProductImage $image): bool => $image->id === $wanted->id);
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
    private function restore(ProductImageUploadDTO $upload, ProductImageLayout $layout): void
    {
        $productId = $upload->productId;
        $product = $this->products->getProductById($productId->value);
        $present = $this->withoutDeleted($productId, $product->images);

        // intentional: variations point to a place in the list, which cannot be counted until the new image is in it.
        if (! self::lists($present, $upload->image)) {
            throw new ExternalServiceUnavailableException('Shopwired', self::UNLISTED_RETRY_SECONDS);
        }

        foreach ($layout->imagesOutOfPlace($present) as $image) {
            $this->images->update($productId, $image);
        }

        foreach ($layout->variationsToRelink($present, $product->variations ?? []) as $variationId => $position) {
            $this->images->linkVariation($productId, IntId::from($variationId), $position);
        }
    }

    /**
     * @param list<ProductImage> $listed
     *
     * @return list<ProductImage>
     *
     * @throws ExternalServiceUnavailableException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    private function withoutDeleted(IntId $productId, array $listed): array
    {
        $deleted = $this->uploads->deletedShopwiredImageIds($productId);

        return \array_values(\array_filter($listed, static fn(ProductImage $image): bool => ! \in_array($image->id, $deleted, true)));
    }
}

<?php

declare(strict_types=1);

namespace App\Application\Catalog\Services;

use App\Application\Catalog\DTOs\ProductImageShopCopyVersionDTO;
use App\Application\Catalog\DTOs\ProductImageUploadAttemptDTO;
use App\Application\Catalog\DTOs\ProductImageUploadDTO;
use App\Application\Catalog\DTOs\ProductImageUploadSubjectDTO;
use App\Application\Contracts\Catalog\ProductImageShopCopyStorageInterface;
use App\Application\Contracts\Catalog\ProductImageUploadRepositoryInterface;
use App\Application\Contracts\Shopwired\ProductClientInterface;
use App\Application\Contracts\Shopwired\ProductImageClientInterface;
use App\Domain\Catalog\Product\ValueObjects\Product;
use App\Domain\Catalog\Product\ValueObjects\ProductImage;
use App\Domain\Catalog\Product\ValueObjects\ProductImageLayout;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Api\ResourceNotAvailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\Exceptions\Infrastructure\StorageOperationFailedException;
use DateTimeImmutable;

/**
 * Adds a shop copy to ShopWired exactly once and saves its new ID, however often it is stopped and run again.
 */
final readonly class ProductImageUploadSenderService
{
    public function __construct(
        private ProductImageUploadRepositoryInterface $uploads,
        private ProductClientInterface $products,
        private ProductImageClientInterface $images,
        private ProductImageShopCopyStorageInterface $shopCopies,
        private EarlierProductImageUploadFinderService $earlierUploads,
    ) {}

    /**
     * @param ProductImageShopCopyVersionDTO $shopCopy The copy to send when no earlier add call turns out to have worked
     *
     * @return ProductImageUploadDTO Of the earlier copy when ShopWired already has that one
     *
     * @throws InvalidApiRequestException When ShopWired refuses the image
     * @throws AuthenticationExpiredException
     * @throws ResourceNotAvailableException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     * @throws RecordNotFoundException
     * @throws StorageOperationFailedException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    public function send(ProductImageUploadSubjectDTO $subject, ProductImageShopCopyVersionDTO $shopCopy): ProductImageUploadDTO
    {
        EarlierProductImageUploadFinderService::waitUntilSettled($subject->attempt);

        $product = $this->products->getProductById($subject->productId->value);
        $image = $this->earlierUploads->find($subject, $product->images);

        if ($image !== null && $subject->attempt !== null) {
            $shopCopy = $subject->attempt->shopCopy;
        } else {
            $image = $this->add($subject, $shopCopy, $product->images);
        }

        $upload = $this->describe($subject, $shopCopy, $product, $image);
        $this->uploads->recordUploaded($upload);

        return $upload;
    }

    /**
     * @param list<ProductImage> $listed
     *
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotAvailableException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     * @throws StorageOperationFailedException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    private function add(ProductImageUploadSubjectDTO $subject, ProductImageShopCopyVersionDTO $shopCopy, array $listed): ProductImage
    {
        $link = $this->shopCopies->temporaryUrl($subject->imageId);

        $this->uploads->recordAttempt($subject->imageId, new ProductImageUploadAttemptDTO(
            shopCopy: $shopCopy,
            knownShopwiredImageIds: \array_column($listed, 'id'),
            attemptedAt: new DateTimeImmutable(),
        ));

        return $this->images->add($subject->productId, $link);
    }

    /**
     * @throws ExternalServiceUnavailableException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    private function describe(ProductImageUploadSubjectDTO $subject, ProductImageShopCopyVersionDTO $shopCopy, Product $product, ProductImage $image): ProductImageUploadDTO
    {
        $replacedId = $subject->shopwiredImageId;
        $layout = ($replacedId === null ? null : $this->layoutAfter($subject, $product, $replacedId, $image)) ?? self::layoutForAltText($image, $subject->altText);

        return new ProductImageUploadDTO(
            imageId: $subject->imageId,
            productId: $subject->productId,
            image: $layout?->image($image->id) ?? $image,
            shopCopy: $shopCopy,
            replacedImageId: $replacedId,
            layout: $layout,
        );
    }

    /**
     * @return ProductImageLayout|null Null when the replaced image is no longer on the product, so it leaves no place to take
     *
     * @throws ExternalServiceUnavailableException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    private function layoutAfter(ProductImageUploadSubjectDTO $subject, Product $product, int $replacedId, ProductImage $image): ?ProductImageLayout
    {
        $gone = [...$this->uploads->deletedShopwiredImageIds($subject->productId), $image->id];
        $before = ProductImageLayout::fromListing(
            \array_values(\array_filter($product->images, static fn(ProductImage $listed): bool => ! \in_array($listed->id, $gone, true))),
            $product->variations ?? [],
        );

        return $before->image($replacedId) === null ? null : $before->withReplacement($replacedId, $image->id, $image->url, $subject->altText);
    }

    /**
     * The add call takes no alt text, so an image that needs one is set afterwards like one with a place to take.
     */
    private static function layoutForAltText(ProductImage $image, ?string $altText): ?ProductImageLayout
    {
        return $altText === null ? null : new ProductImageLayout([new ProductImage($image->id, $image->url, $altText, $image->sortOrder)], []);
    }
}

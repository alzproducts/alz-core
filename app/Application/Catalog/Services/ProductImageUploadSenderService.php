<?php

declare(strict_types=1);

namespace App\Application\Catalog\Services;

use App\Application\Catalog\DTOs\ProductImageShopCopyVersionDTO;
use App\Application\Catalog\DTOs\ProductImageUploadAttemptDTO;
use App\Application\Catalog\DTOs\ProductImageUploadDTO;
use App\Application\Catalog\DTOs\ProductImageUploadSubjectDTO;
use App\Application\Contracts\Catalog\ProductImageFileInspectorInterface;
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
use App\Domain\Exceptions\ValidationFailedException;
use DateTimeImmutable;

/**
 * Adds a shop copy to ShopWired exactly once and saves its new ID, however often it is stopped and run again.
 */
final readonly class ProductImageUploadSenderService
{
    /** ShopWired serves a placeholder of another size for a few seconds after an add. */
    private const int SETTLE_SECONDS = 60;

    public function __construct(
        private ProductImageUploadRepositoryInterface $uploads,
        private ProductClientInterface $products,
        private ProductImageClientInterface $images,
        private ProductImageShopCopyStorageInterface $shopCopies,
        private ProductImageFileInspectorInterface $inspector,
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
        self::waitForEarlierAttempt($subject->attempt);

        $product = $this->products->getProductById($subject->productId->value);
        $image = $this->findEarlierUpload($subject, $product->images);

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
     * @throws ExternalServiceUnavailableException
     */
    private static function waitForEarlierAttempt(?ProductImageUploadAttemptDTO $attempt): void
    {
        if ($attempt === null) {
            return;
        }

        $waitSeconds = $attempt->attemptedAt->getTimestamp() + self::SETTLE_SECONDS - new DateTimeImmutable()->getTimestamp();

        if ($waitSeconds > 0) {
            throw new ExternalServiceUnavailableException('Shopwired', $waitSeconds);
        }
    }

    /**
     * @param list<ProductImage> $listed
     *
     * @throws ResourceNotAvailableException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    private function findEarlierUpload(ProductImageUploadSubjectDTO $subject, array $listed): ?ProductImage
    {
        if ($subject->attempt === null) {
            return null;
        }

        $explained = [
            ...$subject->attempt->knownShopwiredImageIds,
            ...$this->uploads->retiredShopwiredImageIds($subject->productId),
            ...$this->uploads->shopwiredImageIdsOfOtherMasters($subject),
        ];

        foreach ($listed as $image) {
            if (! \in_array($image->id, $explained, true) && $this->isFrom($subject->attempt, $subject, $image)) {
                return $image;
            }
        }

        return null;
    }

    /**
     * @throws ResourceNotAvailableException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    private function isFrom(ProductImageUploadAttemptDTO $attempt, ProductImageUploadSubjectDTO $subject, ProductImage $image): bool
    {
        return ! $this->isFromLaterAttempt($image, $subject, $attempt) && $this->hasSizeOf($image, $attempt->shopCopy);
    }

    /**
     * An image of this attempt would have been on the product already when another image's later attempt listed it.
     *
     * @throws ExternalServiceUnavailableException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    private function isFromLaterAttempt(ProductImage $image, ProductImageUploadSubjectDTO $subject, ProductImageUploadAttemptDTO $attempt): bool
    {
        return \array_any(
            $this->uploads->openAttemptsAfter($subject, $attempt),
            static fn(ProductImageUploadAttemptDTO $later): bool => ! \in_array($image->id, $later->knownShopwiredImageIds, true)
                && $later->shopCopy->width === $attempt->shopCopy->width
                && $later->shopCopy->height === $attempt->shopCopy->height,
        );
    }

    /**
     * @throws ResourceNotAvailableException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     */
    private function hasSizeOf(ProductImage $image, ProductImageShopCopyVersionDTO $shopCopy): bool
    {
        try {
            $file = $this->inspector->inspect($this->images->download($image));
        } catch (ValidationFailedException) {
            return false;
        }

        return $file->width === $shopCopy->width && $file->height === $shopCopy->height;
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
        $layout = $replacedId === null ? null : $this->layoutAfter($subject, $product, $replacedId, $image);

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
        $gone = [...$this->uploads->retiredShopwiredImageIds($subject->productId), $image->id];
        $before = ProductImageLayout::fromListing(
            \array_values(\array_filter($product->images, static fn(ProductImage $listed): bool => ! \in_array($listed->id, $gone, true))),
            $product->variations ?? [],
        );

        return $before->image($replacedId) === null ? null : $before->withReplacement($replacedId, $image->id, $image->url);
    }
}

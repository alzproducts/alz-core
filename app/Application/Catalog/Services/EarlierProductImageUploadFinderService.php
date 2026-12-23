<?php

declare(strict_types=1);

namespace App\Application\Catalog\Services;

use App\Application\Catalog\DTOs\ProductImageShopCopyVersionDTO;
use App\Application\Catalog\DTOs\ProductImageUploadAttemptDTO;
use App\Application\Catalog\DTOs\ProductImageUploadSubjectDTO;
use App\Application\Contracts\Catalog\ProductImageFileInspectorInterface;
use App\Application\Contracts\Catalog\ProductImageUploadRepositoryInterface;
use App\Application\Contracts\Shopwired\ProductImageClientInterface;
use App\Domain\Catalog\Product\ValueObjects\ProductImage;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotAvailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\Exceptions\ValidationFailedException;
use DateTimeImmutable;

/**
 * Finds the image that an add call put in ShopWired when its answer was lost.
 */
final readonly class EarlierProductImageUploadFinderService
{
    /** ShopWired serves a placeholder of another size for a few seconds after an add. */
    private const int SETTLE_SECONDS = 60;

    public function __construct(
        private ProductImageUploadRepositoryInterface $uploads,
        private ProductImageClientInterface $images,
        private ProductImageFileInspectorInterface $inspector,
    ) {}

    /**
     * @throws ExternalServiceUnavailableException When the attempt is too recent for its image to be recognised
     */
    public static function waitUntilSettled(?ProductImageUploadAttemptDTO $attempt): void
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
     * @param list<ProductImage> $listed What ShopWired lists on the product now
     *
     * @return ProductImage|null Null when there was no attempt, or it added nothing
     *
     * @throws ResourceNotAvailableException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    public function find(ProductImageUploadSubjectDTO $subject, array $listed): ?ProductImage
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
}

<?php

declare(strict_types=1);

namespace App\Application\Catalog\UseCases;

use App\Application\Catalog\DTOs\ProductImageRemovalDTO;
use App\Application\Catalog\Services\EarlierProductImageUploadFinderService;
use App\Application\Catalog\Services\ProductImageWorkFinisherService;
use App\Application\Contracts\Catalog\ProductImageRemovalRepositoryInterface;
use App\Application\Contracts\Catalog\ProductImageUploadRepositoryInterface;
use App\Application\Contracts\Shopwired\ProductClientInterface;
use App\Domain\Catalog\Product\Exceptions\ProductImageInUseException;
use App\Domain\Catalog\Product\Resolvers\VariationImageResolver;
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
use App\Domain\ValueObjects\IntId;
use App\Domain\ValueObjects\Uuid;
use Psr\Log\LoggerInterface;

/**
 * Deletes a removed image from ShopWired. Two runs for one product must not overlap.
 */
final readonly class RemoveFromShopwiredUseCase
{
    public function __construct(
        private ProductImageRemovalRepositoryInterface $removals,
        private ProductImageUploadRepositoryInterface $uploads,
        private EarlierProductImageUploadFinderService $earlierUploads,
        private ProductImageWorkFinisherService $finisher,
        private ProductClientInterface $products,
        private LoggerInterface $logger,
    ) {}

    /**
     * Puts the image back on the product's list when a variation started to use it after the check that let staff remove it.
     *
     * @throws InvalidApiRequestException When ShopWired refuses a call; the reason is saved on the image's record
     * @throws AuthenticationExpiredException
     * @throws ResourceNotAvailableException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     * @throws RecordNotFoundException When the image's record is gone
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    public function execute(Uuid $imageId, IntId $productId): void
    {
        $this->logger->info('Removing product image from ShopWired', ['image_id' => $imageId->value]);
        $this->finisher->finishStoppedUploads($productId, wantedId: null);
        $this->finisher->finishStoppedRemovals($productId, $imageId);

        if (! $this->removals->isWaiting($imageId)) {
            $this->logger->info('Product image has nothing left to remove');

            return;
        }

        try {
            $this->remove($this->plan($imageId, $productId));
        } catch (ProductImageInUseException $e) {
            $this->removals->putBack($imageId, 'These variations use the image: ' . \implode(', ', $e->variationSkus));
            $this->logger->warning('Product image kept, because a variation uses it', $e->context());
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
    private function remove(ProductImageRemovalDTO $removal): void
    {
        $this->removals->recordStarted($removal);
        $this->finisher->finishRemoval($removal);
        $this->logger->info('Product image removed from ShopWired', ['shopwired_image_ids' => $removal->shopwiredImageIds]);
    }

    /**
     * @throws ProductImageInUseException
     * @throws AuthenticationExpiredException
     * @throws InvalidApiRequestException
     * @throws ResourceNotAvailableException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     * @throws RecordNotFoundException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    private function plan(Uuid $imageId, IntId $productId): ProductImageRemovalDTO
    {
        $subject = $this->uploads->subject($imageId);
        $shopwiredIds = $this->removals->shopwiredImageIds($imageId);
        if ($shopwiredIds === [] && $subject->attempt === null) {
            return new ProductImageRemovalDTO($imageId, $productId, [], []);
        }

        EarlierProductImageUploadFinderService::waitUntilSettled($subject->attempt);
        $product = $this->products->getProductById($productId->value);
        $earlierUpload = $this->earlierUploads->find($subject, $product->images);
        if ($earlierUpload !== null) {
            $shopwiredIds[] = $earlierUpload->id;
        }

        return new ProductImageRemovalDTO($imageId, $productId, $shopwiredIds, $this->picturesOfVariations($product, $shopwiredIds));
    }

    /**
     * @param list<int> $shopwiredIds The images to delete
     *
     * @return array<int, int> Variation ID => image ID
     *
     * @throws ProductImageInUseException When a variation shows an image that is to be deleted
     * @throws ExternalServiceUnavailableException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    private function picturesOfVariations(Product $product, array $shopwiredIds): array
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

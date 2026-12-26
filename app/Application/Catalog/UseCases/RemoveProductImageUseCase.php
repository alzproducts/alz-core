<?php

declare(strict_types=1);

namespace App\Application\Catalog\UseCases;

use App\Application\Catalog\Services\ProductImageUsageService;
use App\Application\Contracts\Catalog\CatalogSyncDispatcherInterface;
use App\Application\Contracts\Catalog\ProductImageQueryRepositoryInterface;
use App\Application\Contracts\Catalog\ProductImageRemovalRepositoryInterface;
use App\Application\Contracts\Shopwired\ProductClientInterface;
use App\Application\Contracts\Shopwired\ProductRepositoryInterface;
use App\Domain\Catalog\CustomFields\Exceptions\InvalidCustomFieldValueException;
use App\Domain\Catalog\Product\Exceptions\ProductImageInUseException;
use App\Domain\Catalog\Product\Resolvers\VariationImageResolver;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Api\ResourceNotAvailableException;
use App\Domain\Exceptions\Data\MissingRequiredDataException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\IntId;
use App\Domain\ValueObjects\Uuid;
use Psr\Log\LoggerInterface;

/**
 * Takes an image off a product and keeps its record and masters. A queued job deletes it from ShopWired.
 */
final readonly class RemoveProductImageUseCase
{
    public function __construct(
        private ProductImageQueryRepositoryInterface $images,
        private ProductRepositoryInterface $products,
        private ProductClientInterface $shopwired,
        private ProductImageUsageService $usage,
        private ProductImageRemovalRepositoryInterface $removals,
        private CatalogSyncDispatcherInterface $dispatcher,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws ProductImageInUseException When a variation uses the image
     * @throws RecordNotFoundException When the image is not on the product
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotAvailableException
     * @throws InvalidApiResponseException
     * @throws InvalidCustomFieldValueException
     * @throws MissingRequiredDataException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function execute(Uuid $imageId, IntId $productId): void
    {
        $this->logger->info('Removing product image', ['image_id' => $imageId->value, 'product_id' => $productId->value]);
        $shopwiredImageId = $this->images->image($imageId, $productId)->shopwiredImageId;
        if ($shopwiredImageId !== null) {
            $this->refuseUsed($shopwiredImageId, $productId);
        }

        $this->removals->markRemoved($imageId, $productId);
        $this->dispatcher->dispatchImageRemoval($imageId, $productId);
        $this->logger->info('Product image removed', ['shopwired_image_id' => $shopwiredImageId]);
    }

    /**
     * @throws ProductImageInUseException
     * @throws RecordNotFoundException
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotAvailableException
     * @throws InvalidApiResponseException
     * @throws InvalidCustomFieldValueException
     * @throws MissingRequiredDataException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function refuseUsed(int $shopwiredImageId, IntId $productId): void
    {
        $product = $this->products->getProduct($productId);
        if (! \in_array($shopwiredImageId, \array_column($product->images, 'id'), true)) {
            // intentional: the synced copy lists the image this one replaced until the next sync, so only ShopWired knows.
            $this->usage->picturesOfVariations($this->shopwired->getProductById($productId->value), [$shopwiredImageId]);

            return;
        }

        $users = new VariationImageResolver()->variationsShowing([$shopwiredImageId], $product->variations ?? [], $product->images);
        if ($users !== []) {
            throw ProductImageInUseException::by($users);
        }
    }
}

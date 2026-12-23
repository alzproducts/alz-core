<?php

declare(strict_types=1);

namespace App\Application\Contracts\Catalog;

use App\Application\Catalog\DTOs\ProductImageRemovalDTO;
use App\Application\Catalog\DTOs\StaleProductImageDTO;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\IntId;
use App\Domain\ValueObjects\Uuid;
use DateTimeImmutable;

/**
 * Removed images that ShopWired may still hold.
 */
interface ProductImageRemovalRepositoryInterface
{
    /**
     * Marks the image as removed and retires its ShopWired ID. Its record and masters stay.
     *
     * @throws RecordNotFoundException When the image was already removed, belongs to another product or never existed
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function markRemoved(Uuid $imageId, IntId $productId): void;

    /**
     * Whether the image was removed and no delete call has been made for it.
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function isWaiting(Uuid $imageId): bool;

    /**
     * @return list<int> Each ShopWired image that may still hold a picture of this image: its own, and one that a stopped replacement left behind
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function shopwiredImageIds(Uuid $imageId): array;

    /**
     * Removals on the product that stopped after the first delete call may have been made, oldest first. Another image's removal that ShopWired refused is left out.
     *
     * @param Uuid|null $wantedId The image whose removal is included even when ShopWired refused it
     *
     * @return list<ProductImageRemovalDTO>
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function started(IntId $productId, ?Uuid $wantedId): array;

    /**
     * Saves what a retry needs once ShopWired no longer holds the image, and retires every ID in it.
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function recordStarted(ProductImageRemovalDTO $removal): void;

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function recordFinished(Uuid $imageId): void;

    /**
     * Undoes markRemoved() and marks the image as failed.
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function putBack(Uuid $imageId, string $reason): void;

    /**
     * Removals that began before the given time and are still open, except those that ShopWired refused or whose product is gone.
     *
     * @return list<StaleProductImageDTO>
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function openSince(DateTimeImmutable $before): array;
}

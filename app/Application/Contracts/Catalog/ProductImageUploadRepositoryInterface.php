<?php

declare(strict_types=1);

namespace App\Application\Contracts\Catalog;

use App\Application\Catalog\DTOs\ProductImageUploadAttemptDTO;
use App\Application\Catalog\DTOs\ProductImageUploadDTO;
use App\Application\Catalog\DTOs\ProductImageUploadSubjectDTO;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\IntId;
use App\Domain\ValueObjects\Uuid;

interface ProductImageUploadRepositoryInterface
{
    /**
     * @throws RecordNotFoundException When the image's record is gone
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function subject(Uuid $imageId): ProductImageUploadSubjectDTO;

    /**
     * Uploads on the product that stopped after ShopWired's new ID was saved, oldest first. Another image's upload that ShopWired refused is left out.
     *
     * @param Uuid|null $wantedId The image whose upload is included even when ShopWired refused it
     *
     * @return list<ProductImageUploadDTO>
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function unfinished(IntId $productId, ?Uuid $wantedId): array;

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function recordAttempt(Uuid $imageId, ProductImageUploadAttemptDTO $attempt): void;

    /**
     * Saves ShopWired's new ID on the image's record, retires the replaced one and removes a second record that a sync made for the new ID.
     *
     * @throws RecordNotFoundException When the image's record is gone
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function recordUploaded(ProductImageUploadDTO $upload): void;

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function recordLive(ProductImageUploadDTO $upload): void;

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function recordFailure(Uuid $imageId, string $reason): void;

    /**
     * Drops the saved progress of an upload whose new image ShopWired no longer has, so that the next copy is added afresh.
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function forget(Uuid $imageId): void;

    /**
     * @return list<ProductImageUploadAttemptDTO> Add calls for the product's other images that came after this one and whose result was never saved
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function openAttemptsAfter(ProductImageUploadSubjectDTO $subject, ProductImageUploadAttemptDTO $attempt): array;

    /**
     * @return list<int> ShopWired images of the product that were replaced or removed, which ShopWired may still list
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function retiredShopwiredImageIds(IntId $productId): array;

    /**
     * @return list<int> The retired images that count for no place on the product: all but those whose removal has not begun
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function deletedShopwiredImageIds(IntId $productId): array;

    /**
     * @return list<int> ShopWired images of the product's other images that staff uploaded a master for
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function shopwiredImageIdsOfOtherMasters(ProductImageUploadSubjectDTO $subject): array;
}

<?php

declare(strict_types=1);

namespace App\Application\Catalog\Services;

use App\Application\Catalog\DTOs\ProductImageRemovalDTO;
use App\Application\Catalog\DTOs\ProductImageUploadDTO;
use App\Application\Contracts\Catalog\ProductImageRemovalRepositoryInterface;
use App\Application\Contracts\Catalog\ProductImageUploadRepositoryInterface;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotAvailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\IntId;
use App\Domain\ValueObjects\Uuid;
use Psr\Log\LoggerInterface;

/**
 * Finishes started uploads and removals, and saves the reason on the image's record when ShopWired refuses one.
 *
 * A stopped one left the product's images out of order, so finish those before the order is read again.
 */
final readonly class ProductImageWorkFinisherService
{
    public function __construct(
        private ProductImageUploadRepositoryInterface $uploads,
        private ProductImageUploadFinisherService $uploadFinisher,
        private ProductImageRemovalRepositoryInterface $removals,
        private ProductImageRemovalFinisherService $removalFinisher,
        private LoggerInterface $logger,
    ) {}

    /**
     * @param Uuid|null $wantedId The image whose refusal is thrown; that of another one is only saved on its record
     *
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotAvailableException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    public function finishStoppedUploads(IntId $productId, ?Uuid $wantedId): void
    {
        foreach ($this->uploads->unfinished($productId, $wantedId) as $upload) {
            try {
                $this->finishUpload($upload);
            } catch (InvalidApiRequestException $e) {
                $this->throwWhenWanted($e, $upload->imageId, $wantedId);
            }
        }
    }

    /**
     * @param Uuid|null $wantedId The image whose refusal is thrown; that of another one is only saved on its record
     *
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotAvailableException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    public function finishStoppedRemovals(IntId $productId, ?Uuid $wantedId): void
    {
        foreach ($this->removals->started($productId, $wantedId) as $removal) {
            try {
                $this->finishRemoval($removal);
            } catch (InvalidApiRequestException $e) {
                $this->throwWhenWanted($e, $removal->imageId, $wantedId);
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
    public function finishUpload(ProductImageUploadDTO $upload): void
    {
        try {
            $this->uploadFinisher->finish($upload);
        } catch (InvalidApiRequestException $e) {
            $this->uploads->recordFailure($upload->imageId, $e->detail);

            throw $e;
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
    public function finishRemoval(ProductImageRemovalDTO $removal): void
    {
        try {
            $this->removalFinisher->finish($removal);
        } catch (InvalidApiRequestException $e) {
            $this->uploads->recordFailure($removal->imageId, $e->detail);

            throw $e;
        }
    }

    /**
     * @throws InvalidApiRequestException
     */
    private function throwWhenWanted(InvalidApiRequestException $refusal, Uuid $refusedId, ?Uuid $wantedId): void
    {
        if ($wantedId !== null && $refusedId->equals($wantedId)) {
            throw $refusal;
        }

        $this->logger->warning('ShopWired refused stopped work on another image', ['refused_image_id' => $refusedId->value, 'reason' => $refusal->detail]);
    }
}

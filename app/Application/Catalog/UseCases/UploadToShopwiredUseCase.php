<?php

declare(strict_types=1);

namespace App\Application\Catalog\UseCases;

use App\Application\Catalog\DTOs\ProductImageShopCopyVersionDTO;
use App\Application\Catalog\DTOs\ProductImageUploadDTO;
use App\Application\Catalog\DTOs\ProductImageUploadSubjectDTO;
use App\Application\Catalog\Services\ProductImageUploadSenderService;
use App\Application\Catalog\Services\ProductImageWorkFinisherService;
use App\Application\Contracts\Catalog\ProductImageUploadRepositoryInterface;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Api\ResourceNotAvailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\Exceptions\Infrastructure\StorageOperationFailedException;
use App\Domain\ValueObjects\Uuid;
use Psr\Log\LoggerInterface;

/**
 * Makes ShopWired show an image's current shop copy. Two runs for one product must not overlap.
 */
final readonly class UploadToShopwiredUseCase
{
    public function __construct(
        private ProductImageUploadRepositoryInterface $uploads,
        private ProductImageUploadSenderService $sender,
        private ProductImageWorkFinisherService $finisher,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws InvalidApiRequestException When ShopWired refuses a call; the reason is saved on the image's record
     * @throws AuthenticationExpiredException
     * @throws ResourceNotAvailableException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     * @throws RecordNotFoundException When the image's record is gone
     * @throws StorageOperationFailedException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    public function execute(Uuid $imageId): void
    {
        $this->logger->info('Uploading product image to ShopWired', ['image_id' => $imageId->value]);

        $productId = $this->uploads->subject($imageId)->productId;
        $this->finisher->finishStoppedRemovals($productId, wantedId: null);
        $this->finisher->finishStoppedUploads($productId, $imageId);

        $subject = $this->uploads->subject($imageId);

        // intentional: a loop, because a retry can find that ShopWired holds the copy before the one now waiting.
        while ($subject->waitingShopCopy !== null) {
            $this->finisher->finishUpload($this->send($subject, $subject->waitingShopCopy));
            $subject = $this->uploads->subject($imageId);
        }

        $this->logger->info('Product image upload has nothing left to send', ['shopwired_image_id' => $subject->shopwiredImageId]);
    }

    /**
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotAvailableException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     * @throws RecordNotFoundException
     * @throws StorageOperationFailedException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    private function send(ProductImageUploadSubjectDTO $subject, ProductImageShopCopyVersionDTO $shopCopy): ProductImageUploadDTO
    {
        try {
            return $this->sender->send($subject, $shopCopy);
        } catch (InvalidApiRequestException $e) {
            $this->uploads->recordFailure($subject->imageId, $e->detail);

            throw $e;
        }
    }
}

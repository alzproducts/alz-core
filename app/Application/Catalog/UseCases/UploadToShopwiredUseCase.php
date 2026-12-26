<?php

declare(strict_types=1);

namespace App\Application\Catalog\UseCases;

use App\Application\Catalog\DTOs\ProductImageShopCopyVersionDTO;
use App\Application\Catalog\DTOs\ProductImageUploadDTO;
use App\Application\Catalog\DTOs\ProductImageUploadSubjectDTO;
use App\Application\Catalog\Services\ProductImageUploadFinisherService;
use App\Application\Catalog\Services\ProductImageUploadSenderService;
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
        private ProductImageUploadFinisherService $finisher,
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

        // intentional: a stopped upload left the product's images out of order, so it is finished before the order is read again.
        foreach ($this->uploads->unfinished($this->uploads->subject($imageId)) as $unfinished) {
            $this->finishStopped($unfinished, $imageId);
        }

        $subject = $this->uploads->subject($imageId);

        // intentional: a loop, because a retry can find that ShopWired holds the copy before the one now waiting.
        while ($subject->waitingShopCopy !== null) {
            $this->finish($this->send($subject, $subject->waitingShopCopy));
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

    /**
     * @throws InvalidApiRequestException When ShopWired refuses the wanted image; a refusal of another one is only saved on that one's record
     * @throws AuthenticationExpiredException
     * @throws ResourceNotAvailableException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    private function finishStopped(ProductImageUploadDTO $upload, Uuid $wantedId): void
    {
        try {
            $this->finish($upload);
        } catch (InvalidApiRequestException $e) {
            if ($upload->imageId->equals($wantedId)) {
                throw $e;
            }

            $this->logger->warning('ShopWired refused an earlier upload of another image', ['refused_image_id' => $upload->imageId->value, 'reason' => $e->detail]);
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
    private function finish(ProductImageUploadDTO $upload): void
    {
        try {
            $this->finisher->finish($upload);
        } catch (InvalidApiRequestException $e) {
            $this->uploads->recordFailure($upload->imageId, $e->detail);

            throw $e;
        }
    }
}

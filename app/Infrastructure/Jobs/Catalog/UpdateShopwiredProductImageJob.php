<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\Catalog;

use App\Application\Catalog\UseCases\UploadToShopwiredUseCase;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Api\ResourceNotAvailableException;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\Exceptions\Infrastructure\StorageOperationFailedException;
use App\Domain\ValueObjects\IntId;
use App\Domain\ValueObjects\Uuid;
use App\Infrastructure\Jobs\AbstractJob;
use App\Infrastructure\Jobs\Enums\QueueName;
use App\Infrastructure\Jobs\Enums\RetryProfile;
use App\Infrastructure\Jobs\Enums\Vendor;
use App\Infrastructure\Jobs\Middleware\AddLogContext;
use App\Infrastructure\Jobs\Middleware\ServiceRateLimiter;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Queue\Middleware\WithoutOverlapping;

final class UpdateShopwiredProductImageJob extends AbstractJob implements ShouldBeUniqueUntilProcessing
{
    private const int OVERLAP_RELEASE_SECONDS = 10;

    // intentional: outlives $timeout, so a crashed worker's lock frees itself without cutting a live job short.
    private const int OVERLAP_LOCK_EXPIRE_SECONDS = 120;

    public int $timeout = 110;

    public int $uniqueFor = 4 * 3600;

    public function __construct(
        public readonly Uuid $imageId,
        public readonly IntId $productId,
    ) {
        parent::__construct();
        $this->onQueue(QueueName::Default->value);
    }

    /**
     * A waiting job sends whichever copy is current when it runs, so a second one has nothing to add.
     */
    public function uniqueId(): string
    {
        return $this->imageId->value;
    }

    public function retryProfile(): RetryProfile
    {
        return RetryProfile::Change;
    }

    /** @return list<Vendor> */
    public function vendors(): array
    {
        return [Vendor::Shopwired];
    }

    /**
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotAvailableException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     * @throws StorageOperationFailedException
     * @throws DatabaseExceptionInterface
     */
    public function handle(UploadToShopwiredUseCase $useCase): void
    {
        try {
            $useCase->execute($this->imageId);
        } catch (RecordNotFoundException $e) {
            $this->fail($e);
        }
    }

    /** @return list<object> */
    protected function outerMiddleware(): array
    {
        return [
            new AddLogContext(['image_id' => $this->imageId->value]),
            // intentional: per product, because each upload changes the positions of the product's other images.
            new WithoutOverlapping((string) $this->productId->value)
                ->releaseAfter(self::OVERLAP_RELEASE_SECONDS)
                ->expireAfter(self::OVERLAP_LOCK_EXPIRE_SECONDS),
        ];
    }

    /** @return list<object> */
    protected function innerMiddleware(): array
    {
        return [
            ServiceRateLimiter::shopwiredApiBulk(),
        ];
    }
}

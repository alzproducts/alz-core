<?php

declare(strict_types=1);

namespace App\Infrastructure\Catalog\Listeners;

use App\Application\Contracts\Catalog\ProductImageUploadRepositoryInterface;
use App\Domain\Catalog\Product\Events\ProductVersionDerivedEvent;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Infrastructure\Jobs\Catalog\UpdateShopwiredProductImageJob;

final readonly class UpdateShopwiredProductImageListener
{
    public function __construct(
        private ProductImageUploadRepositoryInterface $uploads,
    ) {}

    /**
     * @throws RecordNotFoundException When the image's record is gone
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function handle(ProductVersionDerivedEvent $event): void
    {
        UpdateShopwiredProductImageJob::dispatch($event->imageId, $this->uploads->subject($event->imageId)->productId);
    }
}

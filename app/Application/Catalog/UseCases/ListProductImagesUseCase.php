<?php

declare(strict_types=1);

namespace App\Application\Catalog\UseCases;

use App\Application\Catalog\Results\ProductImageResult;
use App\Application\Contracts\Catalog\ProductImageQueryRepositoryInterface;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\IntId;
use Psr\Log\LoggerInterface;

final readonly class ListProductImagesUseCase
{
    public function __construct(
        private ProductImageQueryRepositoryInterface $images,
        private LoggerInterface $logger,
    ) {}

    /**
     * @return list<ProductImageResult>
     *
     * @throws RecordNotFoundException When there is no such product
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function execute(IntId $productId): array
    {
        $this->logger->info('Listing product images', ['product_id' => $productId->value]);
        $images = $this->images->imagesOf($productId);
        $this->logger->info('Listed product images', ['count' => \count($images)]);

        return $images;
    }
}

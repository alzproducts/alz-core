<?php

declare(strict_types=1);

namespace App\Application\Contracts\ReviewsIo;

use App\Application\Contracts\RepositoryWriteInterface;
use App\Domain\Catalog\Product\ValueObjects\ProductRating;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;

/**
 * @extends RepositoryWriteInterface<ProductRating>
 */
interface ProductRatingRepositoryInterface extends RepositoryWriteInterface
{
    /**
     * @param list<string> $skus
     *
     * @return list<ProductRating>
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function getBySkus(array $skus): array;
}

<?php

declare(strict_types=1);

namespace App\Application\Contracts\ReviewsIo;

use App\Application\Contracts\RepositoryWriteInterface;
use App\Domain\Catalog\Product\ValueObjects\ProductRating;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;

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
     * @throws DatabaseExceptionInterface
     */
    public function getBySkus(array $skus): array;
}

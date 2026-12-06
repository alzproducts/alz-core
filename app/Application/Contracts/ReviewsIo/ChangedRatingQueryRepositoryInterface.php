<?php

declare(strict_types=1);

namespace App\Application\Contracts\ReviewsIo;

use App\Application\Catalog\Commands\ProductRatingChangeCommand;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;

interface ChangedRatingQueryRepositoryInterface
{
    /**
     * @return list<ProductRatingChangeCommand>
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function getProductsWithChangedRatings(): array;
}

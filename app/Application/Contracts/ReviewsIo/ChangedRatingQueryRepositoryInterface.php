<?php

declare(strict_types=1);

namespace App\Application\Contracts\ReviewsIo;

use App\Application\Catalog\Commands\ProductRatingChangeCommand;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;

interface ChangedRatingQueryRepositoryInterface
{
    /**
     * @return list<ProductRatingChangeCommand>
     *
     * @throws DatabaseExceptionInterface
     */
    public function getProductsWithChangedRatings(): array;
}

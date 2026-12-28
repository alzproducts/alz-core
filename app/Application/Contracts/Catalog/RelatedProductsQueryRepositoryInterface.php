<?php

declare(strict_types=1);

namespace App\Application\Contracts\Catalog;

use App\Domain\Catalog\RelatedProducts\ValueObjects\RelatedProductsAlgorithmParams;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\ValueObjects\IntId;

interface RelatedProductsQueryRepositoryInterface
{
    /**
     * @return array<int, list<IntId>>
     *
     * @throws DatabaseExceptionInterface
     */
    public function computeRelatedProducts(RelatedProductsAlgorithmParams $params): array;
}

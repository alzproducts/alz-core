<?php

declare(strict_types=1);

namespace App\Application\Contracts\Catalog;

use App\Domain\Catalog\RelatedProducts\ValueObjects\RelatedProductsAlgorithmParams;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;

interface RelatedProductsAlgorithmParamsRepositoryInterface
{
    /**
     * @throws ResourceNotFoundException
     * @throws DatabaseExceptionInterface
     */
    public function getActiveParams(): RelatedProductsAlgorithmParams;
}

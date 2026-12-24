<?php

declare(strict_types=1);

namespace App\Application\Contracts\Shopwired;

use App\Domain\Catalog\Product\Exceptions\ProductIdentifierResolutionException;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;

interface ProductIdentifierResolverInterface
{
    /**
     * @throws ProductIdentifierResolutionException
     * @throws DatabaseExceptionInterface
     */
    public function resolveToParentProductId(string|int $identifier): int;
}

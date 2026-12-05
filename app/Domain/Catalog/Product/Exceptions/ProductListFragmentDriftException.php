<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Product\Exceptions;

use App\Domain\Exceptions\DomainException;
use Override;

final class ProductListFragmentDriftException extends DomainException
{
    public function __construct(
        public readonly string $productId,
        public readonly string $shape,
    ) {
        parent::__construct('Product list fragment drifted from its rebuilt body');
    }

    #[Override]
    public function context(): array
    {
        return [
            'product_id' => $this->productId,
            'shape' => $this->shape,
        ];
    }
}

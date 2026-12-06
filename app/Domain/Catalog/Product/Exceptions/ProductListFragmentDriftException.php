<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Product\Exceptions;

use App\Domain\Exceptions\AbstractDomainException;
use App\Domain\ValueObjects\Uuid;
use Override;

final class ProductListFragmentDriftException extends AbstractDomainException
{
    public function __construct(
        public readonly Uuid $productId,
        public readonly string $shape,
    ) {
        parent::__construct('Product list fragment drifted from its rebuilt body');
    }

    #[Override]
    public function context(): array
    {
        return [
            'product_id' => $this->productId->value,
            'shape' => $this->shape,
        ];
    }
}

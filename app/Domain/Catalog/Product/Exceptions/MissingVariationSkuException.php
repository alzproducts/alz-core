<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Product\Exceptions;

use App\Domain\Exceptions\DomainException;
use Override;

final class MissingVariationSkuException extends DomainException
{
    public function __construct(
        public readonly int $variationId,
        public readonly int $productExternalId,
    ) {
        parent::__construct('Product variation missing required SKU');
    }

    #[Override]
    public function context(): array
    {
        return [
            'variation_id' => $this->variationId,
            'product_external_id' => $this->productExternalId,
        ];
    }
}

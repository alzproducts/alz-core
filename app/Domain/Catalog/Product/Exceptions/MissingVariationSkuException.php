<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Product\Exceptions;

use App\Domain\Exceptions\AbstractDomainException;
use Override;

final class MissingVariationSkuException extends AbstractDomainException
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

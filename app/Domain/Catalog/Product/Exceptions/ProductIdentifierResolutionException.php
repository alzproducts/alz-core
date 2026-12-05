<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Product\Exceptions;

use App\Domain\Exceptions\AbstractDomainException;
use Override;

final class ProductIdentifierResolutionException extends AbstractDomainException
{
    public function __construct(
        public readonly string|int $identifier,
        public readonly string $identifierType,
    ) {
        parent::__construct('Product identifier could not be resolved');
    }

    public static function skuNotFound(string $sku): self
    {
        return new self($sku, 'sku');
    }

    public static function productIdNotFound(int $productId): self
    {
        return new self($productId, 'product_id');
    }

    #[Override]
    public function context(): array
    {
        return [
            'identifier' => $this->identifier,
            'identifier_type' => $this->identifierType,
        ];
    }
}

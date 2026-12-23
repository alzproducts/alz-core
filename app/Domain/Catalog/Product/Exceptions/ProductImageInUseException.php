<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Product\Exceptions;

use App\Domain\Catalog\Product\ValueObjects\ProductVariation;
use App\Domain\Exceptions\AbstractDomainException;
use Override;

/**
 * The image cannot be removed, because a variation would be left without a picture.
 */
final class ProductImageInUseException extends AbstractDomainException
{
    /**
     * @param non-empty-list<string> $variationSkus
     */
    public function __construct(
        public readonly array $variationSkus,
    ) {
        parent::__construct('A variation uses the image');
    }

    /**
     * @param non-empty-list<ProductVariation> $variations
     */
    public static function by(array $variations): self
    {
        return new self(\array_map(
            static fn(ProductVariation $variation): string => $variation->sku ?? "variation {$variation->id}",
            $variations,
        ));
    }

    /**
     * @return array{variation_skus: non-empty-list<string>}
     */
    #[Override]
    public function context(): array
    {
        return ['variation_skus' => $this->variationSkus];
    }
}

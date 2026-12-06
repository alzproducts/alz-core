<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Product\Validators;

use App\Domain\Catalog\Product\ValueObjects\Product;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Shared\Validation\Contracts\ValidatorInterface;

final readonly class SkuBelongsToProductValidator implements ValidatorInterface
{
    /**
     * @param  list<Sku>  $requiredSkus
     */
    public function __construct(
        private Product $product,
        private array $requiredSkus,
    ) {}

    public function validate(): SkuBelongsToProductResult
    {
        $productSkuValues = \array_map(
            static fn(Sku $sku): string => $sku->value,
            $this->product->allSkus(),
        );
        $lookup = \array_flip($productSkuValues);

        $missingSkus = \array_values(
            \array_filter(
                $this->requiredSkus,
                static fn(Sku $sku): bool => ! isset($lookup[$sku->value]),
            ),
        );

        return new SkuBelongsToProductResult($missingSkus);
    }
}

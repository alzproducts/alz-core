<?php

declare(strict_types=1);

namespace App\Application\Catalog\UseCases;

use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldValueList;
use App\Domain\Catalog\Product\Enums\ProductInclude;
use App\Domain\Catalog\Product\ValueObjects\ProductView;

final readonly class GetProductResult
{
    /**
     * @param list<ProductInclude> $includes
     * @param CustomFieldValueList $customFields The product's custom fields visible to the caller;
     *                                           derived attributes on `$product` still read the full list
     */
    public function __construct(
        public ProductView $product,
        public array $includes,
        public CustomFieldValueList $customFields,
    ) {}

    public function hasInclude(ProductInclude $include): bool
    {
        return \in_array($include, $this->includes, true);
    }
}

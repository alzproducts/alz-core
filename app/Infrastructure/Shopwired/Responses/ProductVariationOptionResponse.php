<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Responses;

use App\Domain\Catalog\Product\ValueObjects\ProductVariationOption;
use App\Infrastructure\Contracts\DomainConvertibleInterface;
use Spatie\LaravelData\Data;

/**
 * @see https://shopwired.readme.io/reference/getproduct
 */
final class ProductVariationOptionResponse extends Data implements DomainConvertibleInterface
{
    /**
     * @param array{id: int, name: string} $option
     */
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly array $option,
    ) {}

    public function toDomain(): ProductVariationOption
    {
        return new ProductVariationOption(
            optionId: $this->option['id'],
            optionName: $this->option['name'],
            valueId: $this->id,
            valueName: $this->name,
        );
    }
}

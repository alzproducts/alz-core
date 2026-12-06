<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Responses;

use App\Domain\Catalog\Product\ValueObjects\PriceUpdateItemResult;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\ValueObjects\IntId;
use App\Infrastructure\Contracts\DomainConvertibleInterface;
use Spatie\LaravelData\Data;

final class PriceUpdateItemResponse extends Data implements DomainConvertibleInterface
{
    public function __construct(
        public readonly string $sku,
        public readonly bool $updated,
        public readonly ?int $productId = null,
        public readonly ?bool $variation = null,
    ) {}

    public function toDomain(): PriceUpdateItemResult
    {
        return new PriceUpdateItemResult(
            sku: Sku::fromTrusted($this->sku),
            updated: $this->updated,
            productId: $this->productId !== null ? IntId::from($this->productId) : null,
            isVariation: $this->variation,
        );
    }
}

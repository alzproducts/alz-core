<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Responses;

use App\Domain\Catalog\Product\ValueObjects\Gtin;
use App\Domain\Catalog\Product\ValueObjects\ProductVariation;
use App\Domain\Catalog\Product\ValueObjects\ProductVariationOption;
use App\Domain\Exceptions\Data\InvalidGtinException;
use App\Domain\Inventory\ValueObjects\Weight;
use App\Infrastructure\Contracts\DomainConvertibleChildInterface;
use Illuminate\Support\Facades\Log;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * @see https://shopwired.readme.io/reference/getproduct
 */
#[MapInputName(SnakeCaseMapper::class)]
final class ProductVariationResponse extends Data implements DomainConvertibleChildInterface
{
    /**
     * @param list<ProductVariationOptionResponse> $values
     */
    public function __construct(
        public readonly int $id,
        public readonly ?string $sku,
        public readonly ?float $price,
        public readonly ?float $costPrice,
        public readonly ?float $salePrice,
        public readonly int $stock,
        public readonly ?float $weight,
        public readonly ?string $gtin,
        public readonly ?string $mpn,
        #[MapInputName('image')]
        public readonly ?int $imageIndex,
        #[DataCollectionOf(ProductVariationOptionResponse::class)]
        public readonly array $values = [],
    ) {}

    public function toDomain(int|string $parentId): ProductVariation
    {
        return new ProductVariation(
            id: $this->id,
            productExternalId: (int) $parentId,
            sku: $this->sku === '' ? null : $this->sku,
            priceOverride: $this->price,
            costPrice: $this->costPrice,
            salePrice: $this->salePrice,
            stock: $this->stock,
            weight: $this->weight === null ? null : Weight::kilogram($this->weight),
            gtin: $this->parseGtin(),
            mpn: $this->mpn,
            imageIndex: $this->imageIndex,
            options: \array_map(
                static fn(ProductVariationOptionResponse $opt): ProductVariationOption => $opt->toDomain(),
                $this->values,
            ),
        );
    }

    private function parseGtin(): ?Gtin
    {
        if ($this->gtin === null || $this->gtin === '' || $this->gtin === ProductResponse::GTIN_NOT_APPLICABLE) {
            return null;
        }

        try {
            return Gtin::fromString($this->gtin);
        } catch (InvalidGtinException $e) {
            Log::warning('Invalid GTIN in product variation', [
                'variation_id' => $this->id,
                'gtin' => $this->gtin,
                'reason' => $e->getMessage(),
            ]);

            return null;
        }
    }
}

<?php

declare(strict_types=1);

namespace Database\Seeders\OrderSlice;

final readonly class LineSpec
{
    public function __construct(
        public string $sku,
        public float $price,
        public float $priceVat,
        public int $vatRate,
        public int $quantity = 1,
        public ?string $skuOverride = null,
    ) {}

    public static function priced(string $sku, LinePrice $price, int $quantity = 1): self
    {
        return new self($sku, $price->price, $price->priceVat, $price->vatRate, $quantity);
    }

    public static function standard(string $sku, float $price, int $quantity = 1): self
    {
        return self::priced($sku, LinePrice::standard($price), $quantity);
    }

    public static function zeroRated(string $sku, float $price, int $quantity = 1): self
    {
        return self::priced($sku, LinePrice::zeroRated($price), $quantity);
    }
}

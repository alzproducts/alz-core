<?php

declare(strict_types=1);

namespace Database\Seeders\OrderSlice;

final readonly class LinePrice
{
    private const int STANDARD_VAT_RATE = 20;

    public function __construct(
        public float $price,
        public float $priceVat,
        public int $vatRate,
    ) {}

    public static function standard(float $price): self
    {
        return new self($price, \round($price * self::STANDARD_VAT_RATE / 100, 2), self::STANDARD_VAT_RATE);
    }

    public static function zeroRated(float $price): self
    {
        return new self($price, 0.0, 0);
    }

    public function isZeroRated(): bool
    {
        return $this->vatRate === 0;
    }
}

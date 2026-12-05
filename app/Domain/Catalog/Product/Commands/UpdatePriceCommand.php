<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Product\Commands;

use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Shared\Money\ValueObjects\Money;
use Webmozart\Assert\Assert;

final readonly class UpdatePriceCommand
{
    public function __construct(
        public Sku $sku,
        public ?Money $price = null,
        public ?Money $salePrice = null,
        public ?Money $rrp = null,
    ) {
        if ($this->price !== null && $this->salePrice !== null && ! $this->clearsSalePrice()) {
            Assert::lessThan(
                $this->salePrice->toGross(),
                $this->price->toGross(),
                \sprintf(
                    'salePrice (£%s) must be less than price (£%s)',
                    \number_format($this->salePrice->toGross(), 2),
                    \number_format($this->price->toGross(), 2),
                ),
            );
        }
    }

    public function clearsSalePrice(): bool
    {
        return $this->salePrice?->isZero() === true;
    }

    public function clearsRrp(): bool
    {
        return $this->rrp?->isZero() === true;
    }

    public function hasAnyUpdate(): bool
    {
        return $this->price !== null
            || $this->salePrice !== null
            || $this->rrp !== null;
    }
}

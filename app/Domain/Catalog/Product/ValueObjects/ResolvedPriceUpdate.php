<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Product\ValueObjects;

use App\Domain\Catalog\Product\Commands\UpdatePriceCommand;
use App\Domain\Shared\Money\ValueObjects\Money;

final readonly class ResolvedPriceUpdate
{
    public function __construct(
        public Sku $sku,
        public UpdatePriceCommand $command,
        public ProductRetailPricing $currentPricing,
        public ProductRetailPricing $effectivePricing,
    ) {}

    public static function fromCommand(
        UpdatePriceCommand $command,
        ProductRetailPricing $currentPricing,
    ): self {
        return new self(
            sku: $command->sku,
            command: $command,
            currentPricing: $currentPricing,
            effectivePricing: self::resolveEffectivePricing($command, $currentPricing),
        );
    }

    private static function resolveEffectivePricing(
        UpdatePriceCommand $command,
        ProductRetailPricing $current,
    ): ProductRetailPricing {
        $effectiveBase = $command->price ?? $current->basePrice;

        $effectiveSale = self::resolveNullablePrice($command->salePrice, $current->salePrice);

        $effectiveRrp = self::resolveNullablePrice($command->rrp, $current->rrp);

        return new ProductRetailPricing(
            basePrice: $effectiveBase,
            salePrice: $effectiveSale,
            rrp: $effectiveRrp,
        );
    }

    private static function resolveNullablePrice(?Money $commanded, ?Money $current): ?Money
    {
        if ($commanded === null) {
            return $current;
        }

        return $commanded->isZero() ? null : $commanded;
    }
}

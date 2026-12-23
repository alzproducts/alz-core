<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Product\ValueObjects;

use App\Domain\Catalog\Product\Commands\UpdatePriceCommand;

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

    /** True when the live pricing holds the requested prices and the current pricing did not. */
    public function tookEffectIn(ProductRetailPricing $livePricing): bool
    {
        return $this->holdsRequestedPrices($livePricing) && ! $this->holdsRequestedPrices($this->currentPricing);
    }

    private function holdsRequestedPrices(ProductRetailPricing $pricing): bool
    {
        $priceHeld = $this->command->price === null
            || $this->command->price->toGross() === $pricing->basePrice->toGross();

        $salePriceHeld = match (true) {
            $this->command->salePrice === null => true,
            $this->command->clearsSalePrice() => ! $pricing->saleActive(),
            default => $this->command->salePrice->toGross() === $pricing->salePrice?->toGross(),
        };

        return $priceHeld && $salePriceHeld;
    }

    private static function resolveEffectivePricing(
        UpdatePriceCommand $command,
        ProductRetailPricing $current,
    ): ProductRetailPricing {
        $effectiveBase = $command->price ?? $current->basePrice;

        $effectiveSale = $command->clearsSalePrice() ? null : $command->salePrice ?? $current->salePrice;

        $effectiveRrp = $command->clearsRrp() ? null : $command->rrp ?? $current->rrp;

        return new ProductRetailPricing(
            basePrice: $effectiveBase,
            salePrice: $effectiveSale,
            rrp: $effectiveRrp,
        );
    }
}

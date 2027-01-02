<?php

declare(strict_types=1);

namespace App\Application\Shopwired\PricingUpdate;

use App\Application\Shopwired\PricingUpdate\Results\FailedPriceUpdateResult;
use App\Application\Shopwired\PricingUpdate\Results\PreFlightValidationResult;
use App\Application\Shopwired\PricingUpdate\Results\SkippedPriceUpdateResult;
use App\Domain\Catalog\Product\Commands\UpdatePriceCommand;
use App\Domain\Catalog\Product\Validators\HasValidRetailPricingValidator;
use App\Domain\Catalog\Product\Validators\PriceChangedValidator;
use App\Domain\Catalog\Product\Validators\PriceCommandsVatRoundTripValidator;
use App\Domain\Catalog\Product\Validators\SkuBelongsToProductValidator;
use App\Domain\Catalog\Product\ValueObjects\EarlierPrices;
use App\Domain\Catalog\Product\ValueObjects\Product;
use App\Domain\Catalog\Product\ValueObjects\ProductRetailPricing;
use App\Domain\Catalog\Product\ValueObjects\ProductVariation;
use App\Domain\Catalog\Product\ValueObjects\ResolvedPriceUpdate;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\Exceptions\ValidationFailedException;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Domain\ValueObjects\TaxRate;
use Webmozart\Assert\Assert;

final class PriceCommandPreFlightService
{
    /**
     * @param list<UpdatePriceCommand> $commands
     *
     * @throws ValidationFailedException
     * @throws DatabaseExceptionInterface
     */
    public static function validateVatRoundTrip(array $commands): void
    {
        (new PriceCommandsVatRoundTripValidator(
            commands: $commands,
            taxRate: TaxRate::standard(),
        ))->validate()->orFail();
    }

    /**
     * @param list<UpdatePriceCommand> $skuUpdates
     * @param array<string, ProductRetailPricing> $currentPrices
     *
     * @throws DatabaseExceptionInterface
     */
    public static function validateCommands(
        array $skuUpdates,
        Product $product,
        array $currentPrices,
        ?EarlierPrices $earlierPrices = null,
    ): PreFlightValidationResult {
        /** @var list<SkippedPriceUpdateResult> $skipped */
        $skipped = [];
        /** @var list<FailedPriceUpdateResult> $permanentFailures */
        $permanentFailures = [];
        /** @var list<ResolvedPriceUpdate> $validated */
        $validated = [];

        $submittedSkus = \array_map(static fn(UpdatePriceCommand $cmd): Sku => $cmd->sku, $skuUpdates);
        $skusWithNewerPrice = self::skusWithNewerPrice($skuUpdates, $product, $currentPrices, $earlierPrices);

        $ownershipResult = (new SkuBelongsToProductValidator(product: $product, requiredSkus: $submittedSkus))->validate();

        /** @var array<string, true> $unownedLookup */
        $unownedLookup = [];
        foreach ($ownershipResult->missingSkus() as $sku) {
            $unownedLookup[$sku->value] = true;
        }

        foreach ($skuUpdates as $command) {
            if (isset($unownedLookup[$command->sku->value])) {
                $permanentFailures[] = new FailedPriceUpdateResult(
                    sku: $command->sku,
                    error: "SKU does not belong to product {$product->id}",
                );

                continue;
            }

            $currentPricing = $currentPrices[$command->sku->value] ?? null;
            Assert::notNull($currentPricing, "Owned SKU {$command->sku->value} must have pricing data");

            $outcome = isset($skusWithNewerPrice[$command->sku->value])
                ? new SkippedPriceUpdateResult($command->sku, 'A newer price was saved after this change was queued', newerPriceKept: true)
                : self::validateSingleCommand($command, $currentPricing);

            match (true) {
                $outcome instanceof ResolvedPriceUpdate => $validated[] = $outcome,
                $outcome instanceof SkippedPriceUpdateResult => $skipped[] = $outcome,
                $outcome instanceof FailedPriceUpdateResult => $permanentFailures[] = $outcome,
            };
        }

        return new PreFlightValidationResult(
            validated: $validated,
            skipped: $skipped,
            permanentFailures: $permanentFailures,
        );
    }

    /**
     * @param list<UpdatePriceCommand> $skuUpdates
     * @param array<string, ProductRetailPricing> $currentPrices
     *
     * @return array<string, true>
     */
    private static function skusWithNewerPrice(array $skuUpdates, Product $product, array $currentPrices, ?EarlierPrices $earlierPrices): array
    {
        $skus = [];

        foreach ($skuUpdates as $update) {
            $currentPrice = ($currentPrices[$update->sku->value] ?? null)?->basePrice;

            if ($update->price !== null && $earlierPrices?->hasNewerPrice($update->sku, $currentPrice, self::ownPrices($update->sku, $skuUpdates, $product)) === true) {
                $skus[$update->sku->value] = true;
            }
        }

        return $skus;
    }

    /**
     * @param list<UpdatePriceCommand> $skuUpdates
     *
     * @return list<Money> the prices these updates give the SKU, its parent's included when it has no price of its own
     */
    private static function ownPrices(Sku $sku, array $skuUpdates, Product $product): array
    {
        $inherits = \array_any(
            $product->variations ?? [],
            static fn(ProductVariation $variation): bool => $variation->sku === $sku->value && $variation->priceOverride === null,
        );
        $prices = [];

        foreach ($skuUpdates as $update) {
            $givesPrice = $update->sku->value === $sku->value || ($inherits && $update->sku->value === $product->sku);

            if ($givesPrice && $update->price !== null) {
                $prices[] = $update->price;
            }
        }

        return $prices;
    }

    /**
     * @throws DatabaseExceptionInterface
     */
    private static function validateSingleCommand(
        UpdatePriceCommand $command,
        ProductRetailPricing $currentPricing,
    ): ResolvedPriceUpdate|SkippedPriceUpdateResult|FailedPriceUpdateResult {
        $resolved = ResolvedPriceUpdate::fromCommand($command, $currentPricing);

        $changeResult = (new PriceChangedValidator(
            proposed: $resolved->effectivePricing,
            current: $currentPricing,
        ))->validate();

        if ($changeResult->failed()) {
            return new SkippedPriceUpdateResult(
                sku: $command->sku,
                reason: $changeResult->reason(),
            );
        }

        $pricingResult = (new HasValidRetailPricingValidator(
            pricing: $resolved->effectivePricing,
        ))->validate();

        if ($pricingResult->failed()) {
            return new FailedPriceUpdateResult(
                sku: $command->sku,
                error: $pricingResult->reason(),
            );
        }

        return $resolved;
    }
}

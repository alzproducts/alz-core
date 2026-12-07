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
use App\Domain\Catalog\Product\ValueObjects\Product;
use App\Domain\Catalog\Product\ValueObjects\ProductRetailPricing;
use App\Domain\Catalog\Product\ValueObjects\ResolvedPriceUpdate;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\Exceptions\ValidationFailedException;
use App\Domain\ValueObjects\TaxRate;
use Webmozart\Assert\Assert;

final class PriceCommandPreFlightService
{
    /**
     * @param list<UpdatePriceCommand> $commands
     *
     * @throws ValidationFailedException
     * @throws ExternalServiceUnavailableException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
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
     * @throws ExternalServiceUnavailableException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    public static function validateCommands(
        array $skuUpdates,
        Product $product,
        array $currentPrices,
    ): PreFlightValidationResult {
        /** @var list<SkippedPriceUpdateResult> $skipped */
        $skipped = [];
        /** @var list<FailedPriceUpdateResult> $permanentFailures */
        $permanentFailures = [];
        /** @var list<ResolvedPriceUpdate> $validated */
        $validated = [];

        $submittedSkus = \array_map(
            static fn(UpdatePriceCommand $cmd): Sku => $cmd->sku,
            $skuUpdates,
        );

        $ownershipResult = (new SkuBelongsToProductValidator(
            product: $product,
            requiredSkus: $submittedSkus,
        ))->validate();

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

            $outcome = self::validateSingleCommand($command, $currentPricing);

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
     * @throws ExternalServiceUnavailableException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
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

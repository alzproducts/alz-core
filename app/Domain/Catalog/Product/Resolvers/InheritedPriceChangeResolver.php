<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Product\Resolvers;

use App\Domain\Catalog\Product\Transformers\ProductRetailPricingTransformer;
use App\Domain\Catalog\Product\Validators\PriceChangedValidator;
use App\Domain\Catalog\Product\ValueObjects\Product;
use App\Domain\Catalog\Product\ValueObjects\ProductRetailPricing;
use App\Domain\Catalog\Product\ValueObjects\SkuPriceChange;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;

final class InheritedPriceChangeResolver
{
    /**
     * The variations whose pricing moves only because their parent's did.
     *
     * @param Product $before the product as it stood before the changes
     * @param list<SkuPriceChange> $changes
     *
     * @return list<SkuPriceChange>
     *
     * @throws ExternalServiceUnavailableException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    public static function resolve(Product $before, array $changes): array
    {
        $parentChange = \array_find($changes, static fn(SkuPriceChange $change): bool => $change->sku->value === $before->sku);

        if ($parentChange === null) {
            return [];
        }

        $alreadyChanged = \array_map(static fn(SkuPriceChange $change): string => $change->sku->value, $changes);

        return \array_values(\array_filter(
            self::variationChangesUnder($parentChange->newPrices, $before),
            static fn(SkuPriceChange $change): bool => ! \in_array($change->sku->value, $alreadyChanged, true),
        ));
    }

    /**
     * @return list<SkuPriceChange>
     *
     * @throws ExternalServiceUnavailableException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    private static function variationChangesUnder(ProductRetailPricing $newParentPricing, Product $before): array
    {
        $previousPrices = ProductRetailPricingTransformer::fromProduct($before);
        $newPrices = ProductRetailPricingTransformer::variationsUnderParentPricing($before, $newParentPricing);
        $changes = [];

        foreach ($before->allSkus() as $sku) {
            $previous = $previousPrices[$sku->value] ?? null;
            $new = $newPrices[$sku->value] ?? null;

            if (self::hasMoved($previous, $new)) {
                $changes[] = new SkuPriceChange($sku, $previous, $new);
            }
        }

        return $changes;
    }

    /**
     * @phpstan-assert-if-true !null $previous
     * @phpstan-assert-if-true !null $new
     *
     * @throws ExternalServiceUnavailableException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    private static function hasMoved(?ProductRetailPricing $previous, ?ProductRetailPricing $new): bool
    {
        return $previous !== null
            && $new !== null
            && (new PriceChangedValidator(proposed: $new, current: $previous))->validate()->passed();
    }
}

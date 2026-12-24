<?php

declare(strict_types=1);

namespace App\Application\Shopwired\PricingUpdate;

use App\Application\Shopwired\PricingUpdate\Results\BatchApiResult;
use App\Domain\Catalog\Product\Transformers\ProductRetailPricingTransformer;
use App\Domain\Catalog\Product\ValueObjects\Product;
use App\Domain\Catalog\Product\ValueObjects\ResolvedPriceUpdate;
use App\Domain\Catalog\Product\ValueObjects\Sku;

final class UnansweredPriceUpdateResolver
{
    /**
     * intentional: a price ShopWired saved without answering counts as updated, because a retry finds it unchanged and skips it.
     *
     * @param array<string, ResolvedPriceUpdate> $sentBySku
     * @param Product|null $readBack the product read from ShopWired after the write, null when that read failed
     */
    public static function resolve(BatchApiResult $apiResult, array $sentBySku, ?Product $readBack): BatchApiResult
    {
        if ($readBack === null || $apiResult->temporaryFailures === []) {
            return $apiResult;
        }

        $unanswered = \array_diff_key($sentBySku, self::answeredSkus($apiResult));
        $saved = self::savedSkus($unanswered, $readBack);

        return new BatchApiResult(
            updatedSkus: [...$apiResult->updatedSkus, ...$saved],
            permanentFailures: $apiResult->permanentFailures,
            temporaryFailures: \count($saved) === \count($unanswered) ? [] : $apiResult->temporaryFailures,
        );
    }

    /**
     * @param array<string, ResolvedPriceUpdate> $unanswered
     *
     * @return list<Sku>
     */
    private static function savedSkus(array $unanswered, Product $readBack): array
    {
        $livePrices = ProductRetailPricingTransformer::fromProduct($readBack);
        $saved = [];

        foreach ($unanswered as $sent) {
            $livePricing = $livePrices[$sent->sku->value] ?? null;

            if ($livePricing !== null && $sent->tookEffectIn($livePricing)) {
                $saved[] = $sent->sku;
            }
        }

        return $saved;
    }

    /** @return array<string, true> */
    private static function answeredSkus(BatchApiResult $apiResult): array
    {
        $answered = [];

        foreach ($apiResult->updatedSkus as $sku) {
            $answered[$sku->value] = true;
        }

        foreach ($apiResult->permanentFailures as $failure) {
            if ($failure->sku !== null) {
                $answered[$failure->sku->value] = true;
            }
        }

        return $answered;
    }
}

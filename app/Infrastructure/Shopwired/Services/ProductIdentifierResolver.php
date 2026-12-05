<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Services;

use App\Application\Contracts\Shopwired\ProductIdentifierResolverInterface;
use App\Domain\Catalog\Product\Exceptions\ProductIdentifierResolutionException;
use App\Infrastructure\Catalog\Product\Models\ProductModel;
use App\Infrastructure\Catalog\Product\Models\ProductVariationModel;
use Illuminate\Support\Facades\Log;

final readonly class ProductIdentifierResolver implements ProductIdentifierResolverInterface
{
    /**
     * {@inheritDoc}
     *
     * @throws ProductIdentifierResolutionException
     */
    public function resolveToParentProductId(string|int $identifier): int
    {
        if (\is_int($identifier)) {
            return $this->resolveProductId($identifier);
        }

        return $this->resolveSkuToProductId($identifier);
    }

    /**
     * @throws ProductIdentifierResolutionException
     */
    private function resolveProductId(int $productId): int
    {
        $product = ProductModel::query()
            ->where('external_id', $productId)
            ->first(['external_id']);

        if ($product === null) {
            throw ProductIdentifierResolutionException::productIdNotFound($productId);
        }

        return $productId;
    }

    /**
     * @throws ProductIdentifierResolutionException
     */
    private function resolveSkuToProductId(string $sku): int
    {
        $product = ProductModel::query()
            ->where('sku', $sku)
            ->first(['external_id']);

        if ($product !== null) {
            return $product->external_id;
        }

        Log::debug('Product not found by SKU, trying variation', ['sku' => $sku]);

        $variation = ProductVariationModel::query()
            ->where('sku', $sku)
            ->first(['product_external_id']);

        if ($variation !== null) {
            return $variation->product_external_id;
        }

        throw ProductIdentifierResolutionException::skuNotFound($sku);
    }
}

<?php

declare(strict_types=1);

namespace App\Application\Contracts\Linnworks;

use App\Domain\Catalog\Product\ValueObjects\ProductSupplier;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;

interface StockItemSupplierRepositoryInterface
{
    /**
     * @param array<string, float> $purchasePricesBySku
     *
     * @throws DatabaseExceptionInterface
     */
    public function bulkUpdatePurchasePrices(string $supplierName, array $purchasePricesBySku): void;

    /**
     * @param list<string> $skus
     *
     * @return array<string, list<ProductSupplier>>
     *
     * @throws DatabaseExceptionInterface
     */
    public function getSuppliersBySkus(array $skus): array;
}

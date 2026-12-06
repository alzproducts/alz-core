<?php

declare(strict_types=1);

namespace App\Infrastructure\Linnworks\Listeners;

use App\Domain\Catalog\Product\Events\SkuRetailPricingUpdatedEvent;
use App\Infrastructure\Jobs\Linnworks\UpdateLinnworksSellingPriceEpsJob;

final class UpdateLinnworksSellingPriceEpsListener
{
    public function handle(SkuRetailPricingUpdatedEvent $event): void
    {
        UpdateLinnworksSellingPriceEpsJob::dispatch(
            productId: $event->productId,
            sku: $event->sku,
        );
    }
}

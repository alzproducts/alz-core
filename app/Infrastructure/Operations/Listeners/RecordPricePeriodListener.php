<?php

declare(strict_types=1);

namespace App\Infrastructure\Operations\Listeners;

use App\Domain\Catalog\Product\Events\SkuRetailPricingUpdatedEvent;
use App\Infrastructure\Jobs\Operations\RecordPricePeriodJob;

final class RecordPricePeriodListener
{
    public function handle(SkuRetailPricingUpdatedEvent $event): void
    {
        RecordPricePeriodJob::dispatch($event->sku, $event->newPrices, $event->changedAt);
    }
}

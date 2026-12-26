<?php

declare(strict_types=1);

namespace App\Infrastructure\Catalog\Listeners;

use App\Domain\Catalog\Product\Events\MasterCreatedEvent;
use App\Infrastructure\Jobs\Catalog\UpdateProductImageShopCopyJob;

final class UpdateProductImageShopCopyListener
{
    public function handle(MasterCreatedEvent $event): void
    {
        UpdateProductImageShopCopyJob::dispatch($event->imageId);
    }
}

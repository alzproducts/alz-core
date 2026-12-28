<?php

declare(strict_types=1);

namespace App\Application\Contracts\Shopwired;

use App\Domain\ValueObjects\IntId;

interface SaleReconciliationDispatcherInterface
{
    public function dispatchNow(IntId $productId): void;

    /** Checks the product in a few minutes, once a price change has settled. */
    public function dispatchReconciliation(IntId $productId): void;
}

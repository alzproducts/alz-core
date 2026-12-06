<?php

declare(strict_types=1);

namespace App\Application\Contracts\Shopwired;

use App\Domain\ValueObjects\IntId;

interface SaleReconciliationDispatcherInterface
{
    public function dispatchAddToSale(IntId $productId): void;

    public function dispatchRemoveFromSale(IntId $productId): void;

    public function dispatchReconciliation(IntId $productId): void;
}

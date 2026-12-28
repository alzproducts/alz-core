<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Dispatchers;

use App\Application\Contracts\Shopwired\SaleReconciliationDispatcherInterface;
use App\Domain\ValueObjects\IntId;
use App\Infrastructure\Jobs\Shopwired\ReconcileProductSaleStateJob;
use Override;

final readonly class QueuedSaleReconciliationDispatcher implements SaleReconciliationDispatcherInterface
{
    private const int RECONCILIATION_DELAY_SECONDS = 300;

    #[Override]
    public function dispatchNow(IntId $productId): void
    {
        ReconcileProductSaleStateJob::dispatch($productId);
    }

    #[Override]
    public function dispatchReconciliation(IntId $productId): void
    {
        ReconcileProductSaleStateJob::dispatch($productId)
            ->delay(\now()->addSeconds(self::RECONCILIATION_DELAY_SECONDS));
    }
}

<?php

declare(strict_types=1);

namespace App\Infrastructure\OrderRefund\Dispatchers;

use App\Application\Contracts\OrderRefund\OrderRefundDispatcherInterface;
use App\Domain\OrderRefund\Enums\RefundStep;
use App\Infrastructure\Jobs\OrderRefund\ProcessOrderRefundJob;
use App\Infrastructure\Jobs\OrderRefund\ProcessRefundStepJob;
use App\Infrastructure\Jobs\OrderRefund\ReconcileUnconfirmedRefundJob;
use Override;

final readonly class QueuedOrderRefundDispatcher implements OrderRefundDispatcherInterface
{
    #[Override]
    public function dispatchSend(string $staffRefundId): void
    {
        ProcessOrderRefundJob::dispatch($staffRefundId)->afterCommit();
    }

    #[Override]
    public function dispatchLook(string $staffRefundId): void
    {
        ReconcileUnconfirmedRefundJob::dispatch($staffRefundId)->afterCommit();
    }

    #[Override]
    public function dispatchStep(string $staffRefundId, RefundStep $step): void
    {
        ProcessRefundStepJob::dispatch($staffRefundId, $step)->afterCommit();
    }
}

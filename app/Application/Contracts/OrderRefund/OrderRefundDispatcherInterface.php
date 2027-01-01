<?php

declare(strict_types=1);

namespace App\Application\Contracts\OrderRefund;

use App\Domain\OrderRefund\Enums\RefundStep;

interface OrderRefundDispatcherInterface
{
    public function dispatchSend(string $staffRefundId): void;

    public function dispatchLook(string $staffRefundId): void;

    public function dispatchStep(string $staffRefundId, RefundStep $step): void;
}

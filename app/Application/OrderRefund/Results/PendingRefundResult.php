<?php

declare(strict_types=1);

namespace App\Application\OrderRefund\Results;

use App\Application\OrderRefund\DTOs\LinnworksRefundDTO;
use App\Application\OrderRefund\DTOs\RefundOrderDTO;
use App\Application\OrderRefund\DTOs\StaffRefundDTO;

final readonly class PendingRefundResult
{
    public function __construct(
        public LinnworksRefundDTO $refund,
        public ?RefundOrderDTO $order,
        public ?StaffRefundDTO $started,
    ) {}
}

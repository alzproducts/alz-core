<?php

declare(strict_types=1);

namespace App\Application\OrderRefund\Results;

use App\Application\OrderRefund\DTOs\LinnworksRefundDTO;
use App\Application\OrderRefund\DTOs\RefundAssessmentDTO;
use App\Application\OrderRefund\DTOs\RefundOrderDTO;
use App\Application\OrderRefund\DTOs\StaffRefundDTO;

final readonly class RefundPreviewResult
{
    public function __construct(
        public LinnworksRefundDTO $refund,
        public ?RefundOrderDTO $order,
        public ?RefundAssessmentDTO $assessment,
        public ?StaffRefundDTO $started,
    ) {}
}

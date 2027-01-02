<?php

declare(strict_types=1);

namespace App\Application\OrderRefund\DTOs;

use App\Domain\OrderRefund\ValueObjects\PenceAmount;
use App\Domain\OrderRefund\ValueObjects\RefundableOrder;
use App\Domain\OrderRefund\ValueObjects\RefundDecision;

final readonly class RefundAssessmentDTO
{
    public function __construct(
        public RefundableOrder $order,
        public ?PenceAmount $amount,
        public RefundDecision $decision,
    ) {}
}

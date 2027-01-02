<?php

declare(strict_types=1);

namespace App\Application\OrderRefund\DTOs;

use App\Domain\OrderRefund\ValueObjects\PenceAmount;

final readonly class RefundReceiptDTO
{
    public function __construct(
        public PenceAmount $total,
        public PenceAmount $vat,
    ) {}
}

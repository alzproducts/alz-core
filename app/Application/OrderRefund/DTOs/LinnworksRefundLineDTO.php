<?php

declare(strict_types=1);

namespace App\Application\OrderRefund\DTOs;

use App\Domain\OrderRefund\ValueObjects\PenceAmount;
use App\Domain\ValueObjects\Guid;

final readonly class LinnworksRefundLineDTO
{
    public function __construct(
        public PenceAmount $amount,
        public bool $isShipping,
        public ?Guid $orderItemId,
    ) {}
}

<?php

declare(strict_types=1);

namespace App\Application\OrderRefund\DTOs;

final readonly class RefundOrderDTO
{
    public function __construct(
        public int $externalId,
        public int $reference,
    ) {}
}

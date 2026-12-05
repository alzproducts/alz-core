<?php

declare(strict_types=1);

namespace App\Application\Shopwired\DTOs;

use App\Domain\Catalog\Order\ValueObjects\OrderRefund;
use App\Domain\ValueObjects\IntId;

final readonly class WebhookOrderRefundResultDTO
{
    public function __construct(
        public IntId $orderId,
        public OrderRefund $refund,
    ) {}
}

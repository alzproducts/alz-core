<?php

declare(strict_types=1);

namespace App\Infrastructure\Linnworks\Requests;

use App\Domain\ValueObjects\Guid;

final readonly class ActionRefundRequest
{
    public function __construct(
        private int $refundHeaderId,
        private Guid $orderId,
    ) {}

    /**
     * @return array{RefundHeaderId: int, OrderId: string}
     */
    public function toArray(): array
    {
        return [
            'RefundHeaderId' => $this->refundHeaderId,
            'OrderId' => $this->orderId->value,
        ];
    }
}

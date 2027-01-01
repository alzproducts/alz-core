<?php

declare(strict_types=1);

namespace App\Application\OrderRefund\DTOs;

use App\Domain\QuickBooks\OrderSync\Enums\SupportedVatRate;
use App\Domain\ValueObjects\Guid;

final readonly class RefundOrderRatesDTO
{
    /**
     * @param array<string, RefundOrderItemDTO> $items by lower-case Linnworks order line ID
     */
    public function __construct(
        private array $items,
        public ?SupportedVatRate $shippingVatRate,
    ) {}

    public function item(?Guid $orderItemId): ?RefundOrderItemDTO
    {
        return $orderItemId === null ? null : $this->items[\mb_strtolower($orderItemId->value)] ?? null;
    }
}

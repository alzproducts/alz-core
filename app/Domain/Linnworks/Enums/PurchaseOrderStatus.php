<?php

declare(strict_types=1);

namespace App\Domain\Linnworks\Enums;

enum PurchaseOrderStatus: string
{
    case Pending = 'PENDING';
    case Open = 'OPEN';
    case Partial = 'PARTIAL';
    case Delivered = 'DELIVERED';

    /**
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Pending => [self::Open],
            self::Open => [self::Partial, self::Delivered],
            self::Partial => [self::Delivered],
            self::Delivered => [],
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return match ($this) {
            self::Pending => $target === self::Open,
            self::Open => $target === self::Partial || $target === self::Delivered,
            self::Partial => $target === self::Delivered,
            self::Delivered => false,
        };
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\OrderRefund\Enums;

enum RefundStep: string
{
    case ShopWired = 'shopwired';
    case Linnworks = 'linnworks';
    case Status = 'status';
    case Receipt = 'receipt';

    public function next(): ?self
    {
        return match ($this) {
            self::ShopWired => self::Linnworks,
            self::Linnworks => self::Status,
            self::Status => self::Receipt,
            self::Receipt => null,
        };
    }

    /**
     * @return list<self>
     */
    public static function afterShopWired(): array
    {
        return [self::Linnworks, self::Status, self::Receipt];
    }

    public function label(): string
    {
        return match ($this) {
            self::ShopWired => 'ShopWired refund',
            self::Linnworks => 'Linnworks refund',
            self::Status => 'ShopWired order status',
            self::Receipt => 'QuickBooks refund receipt',
        };
    }
}

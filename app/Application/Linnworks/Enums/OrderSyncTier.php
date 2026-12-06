<?php

declare(strict_types=1);

namespace App\Application\Linnworks\Enums;

use DateTimeImmutable;

enum OrderSyncTier: string
{
    case Hourly = 'hourly';
    case Daily = 'daily';
    case Weekly = 'weekly';
    case Monthly = 'monthly';

    public const int GET_ORDERS_MAX_LOOKBACK_DAYS = 30;

    public const int MONTHLY_LOOKBACK_DAYS = self::GET_ORDERS_MAX_LOOKBACK_DAYS - 2;

    public function fromDate(DateTimeImmutable $now): DateTimeImmutable
    {
        return match ($this) {
            self::Hourly => $now->modify('-1 hour'),
            self::Daily => $now->modify('-2 days'),
            self::Weekly => $now->modify('-2 weeks'),
            self::Monthly => $now->modify('-' . self::MONTHLY_LOOKBACK_DAYS . ' days'),
        };
    }
}

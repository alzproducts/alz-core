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

    public function fromDate(): DateTimeImmutable
    {
        return match ($this) {
            self::Hourly => new DateTimeImmutable('-1 hour'),
            self::Daily => new DateTimeImmutable('-2 days'),
            self::Weekly => new DateTimeImmutable('-2 weeks'),
            self::Monthly => new DateTimeImmutable('-28 days'),
        };
    }
}

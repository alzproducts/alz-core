<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Enums;

enum ShopwiredTraffic: string
{
    case Background = 'background';

    case Web = 'web';

    private const int TWO_WAITS_FIT_A_30_SECOND_JOB_MS = 12_000;

    public function maxWaitMs(): int
    {
        return match ($this) {
            self::Background => self::TWO_WAITS_FIT_A_30_SECOND_JOB_MS,
            self::Web => 5_000,
        };
    }
}

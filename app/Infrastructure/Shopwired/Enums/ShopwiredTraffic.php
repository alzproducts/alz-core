<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Enums;

enum ShopwiredTraffic: string
{
    case Background = 'background';

    case Web = 'web';

    public function maxWaitMs(): int
    {
        return match ($this) {
            self::Background => 20_000,
            self::Web => 2_000,
        };
    }
}

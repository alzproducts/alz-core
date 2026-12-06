<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired;

enum RetryStrategy: string
{
    case Background = 'background';

    case Urgent = 'urgent';

    public function times(): int
    {
        return match ($this) {
            self::Background => 5,
            self::Urgent => 2,
        };
    }

    public function baseDelayMs(): int
    {
        return match ($this) {
            self::Background => 500,
            self::Urgent => 100,
        };
    }

    public function useExponentialBackoff(): bool
    {
        return $this === self::Background;
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\OrderRefund\Enums;

enum RefundState: string
{
    case Queued = 'queued';
    case Sending = 'sending';
    case Unconfirmed = 'unconfirmed';
    case Made = 'made';
    case Refused = 'refused';
    case Missing = 'missing';

    /**
     * True while ShopWired may be making the refund, so no other refund on the order may be sent.
     */
    public function holdsOrder(): bool
    {
        return match ($this) {
            self::Sending, self::Unconfirmed => true,
            self::Queued, self::Made, self::Refused, self::Missing => false,
        };
    }

    /**
     * @return list<self>
     */
    public static function holdingOrder(): array
    {
        return \array_values(\array_filter(self::cases(), static fn(self $state): bool => $state->holdsOrder()));
    }
}

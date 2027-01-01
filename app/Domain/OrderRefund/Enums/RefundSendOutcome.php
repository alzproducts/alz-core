<?php

declare(strict_types=1);

namespace App\Domain\OrderRefund\Enums;

enum RefundSendOutcome
{
    case Made;

    case Refused;

    /** The request never left alz-core, so it is safe to send again. */
    case NotSent;

    /** ShopWired may have made the refund. Only looking at the order can tell. */
    case Unconfirmed;

    private const int REQUEST_TIMEOUT = 408;

    public static function fromStatus(?int $status): self
    {
        return match (true) {
            $status === null, $status === self::REQUEST_TIMEOUT => self::Unconfirmed,
            $status >= 200 && $status < 300 => self::Made,
            $status >= 400 && $status < 500 => self::Refused,
            default => self::Unconfirmed,
        };
    }
}

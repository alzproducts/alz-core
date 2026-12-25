<?php

declare(strict_types=1);

namespace Tests\Advanced\Stock;

enum PushReply
{
    case Accepted;
    case Refused;
    case AppliedReplyLost;
    case AppliedReplyUnreadable;

    public function reachesShop(): bool
    {
        return $this !== self::Refused;
    }
}

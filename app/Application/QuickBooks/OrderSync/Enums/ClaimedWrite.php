<?php

declare(strict_types=1);

namespace App\Application\QuickBooks\OrderSync\Enums;

enum ClaimedWrite
{
    case Written;

    case ClaimLost;

    public static function fromRowWritten(bool $written): self
    {
        return $written ? self::Written : self::ClaimLost;
    }
}

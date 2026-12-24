<?php

declare(strict_types=1);

namespace Tests\Advanced\QuickBooksCustomers;

/**
 * What goes wrong with one call of a sync. The first case is no fault, so failing histories shrink towards it.
 */
enum CallFault: int
{
    case None = 0;

    case Unavailable = 1;

    case TimedOutUnsaved = 2;

    case TimedOutSaved = 3;

    case AnotherRunCreatesFirst = 4;

    public function endsTheSync(): bool
    {
        return match ($this) {
            self::None, self::AnotherRunCreatesFirst => false,
            self::Unavailable, self::TimedOutUnsaved, self::TimedOutSaved => true,
        };
    }
}

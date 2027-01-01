<?php

declare(strict_types=1);

namespace App\Domain\OrderRefund\Resolvers;

use App\Domain\Shared\ValueObjects\Deadline;
use DateTimeImmutable;

final class RefundLookTimesResolver
{
    /** Minutes after the first look, which happens at once. */
    private const array MINUTES_AFTER_FIRST_LOOK = [1, 5, 15, 30, 60];

    private const int SECONDS_PER_MINUTE = 60;

    /**
     * @return DateTimeImmutable|null null when the last look has been taken
     */
    public static function next(DateTimeImmutable $unconfirmedSince, int $looksTaken): ?DateTimeImmutable
    {
        $minutes = self::MINUTES_AFTER_FIRST_LOOK[$looksTaken - 1] ?? null;

        return $minutes === null ? null : Deadline::after($unconfirmedSince, $minutes * self::SECONDS_PER_MINUTE)->at;
    }
}

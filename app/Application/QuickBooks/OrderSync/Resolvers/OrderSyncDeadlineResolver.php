<?php

declare(strict_types=1);

namespace App\Application\QuickBooks\OrderSync\Resolvers;

use App\Application\QuickBooks\OrderSync\DTOs\ClaimedOrderDTO;
use App\Domain\Shared\ValueObjects\Deadline;

final class OrderSyncDeadlineResolver
{
    private const int TIMED_OUT_BATCH_LATE_POST_SECONDS = 120;

    private const int RECLAIM_SAFETY_BUFFER_SECONDS = 30;

    private const int LEASE_MARGIN_SECONDS = self::TIMED_OUT_BATCH_LATE_POST_SECONDS + self::RECLAIM_SAFETY_BUFFER_SECONDS;

    /**
     * @param list<ClaimedOrderDTO> $claimed
     */
    public static function resolve(array $claimed, Deadline $caller): Deadline
    {
        return \array_reduce(
            $claimed,
            static fn(Deadline $earliest, ClaimedOrderDTO $order): Deadline
                => $earliest->earlier(Deadline::before($order->claim->leaseExpiresAt, self::LEASE_MARGIN_SECONDS)),
            $caller,
        );
    }
}

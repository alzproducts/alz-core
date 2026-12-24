<?php

declare(strict_types=1);

namespace Tests\Advanced\Stock;

/**
 * One step of a history, decoded from one whole number so that a failing history shrinks one number at a time. The
 * lowest numbers set a SKU's stock, the next run the changes sync, and the highest run the full sync.
 */
final readonly class StockSyncStep
{
    private const int QUANTITIES = 5;

    private const int SETS = StockSyncWorld::SKUS * self::QUANTITIES;

    private const int REPLIES = 4;

    /** The replies to two batches, then whether the worker dies. */
    private const int PUSH_RESULTS = self::REPLIES * self::REPLIES * 2;

    public const int LAST_WITHOUT_FULL_SYNC = self::SETS + self::PUSH_RESULTS - 1;

    public const int LAST = self::SETS + 2 * self::PUSH_RESULTS - 1;

    private const array ANY_REPLY = [
        PushReply::Accepted,
        PushReply::Refused,
        PushReply::AppliedReplyLost,
        PushReply::AppliedReplyUnreadable,
    ];

    private const array ACCEPTED_OR_REFUSED = [
        PushReply::Accepted,
        PushReply::Refused,
        PushReply::Accepted,
        PushReply::Refused,
    ];

    public static function applyWithAnyFailure(int $number, StockSyncWorld $world): void
    {
        self::apply($number, $world, self::ANY_REPLY, true);
    }

    public static function applyWithRefusalsOnly(int $number, StockSyncWorld $world): void
    {
        self::apply($number, $world, self::ACCEPTED_OR_REFUSED, false);
    }

    /**
     * @param array{PushReply, PushReply, PushReply, PushReply} $replies
     */
    private static function apply(int $number, StockSyncWorld $world, array $replies, bool $workerMayDie): void
    {
        if ($number < self::SETS) {
            $world->linnworks->setStock(
                StockSyncWorld::sku($number % StockSyncWorld::SKUS),
                \intdiv($number, StockSyncWorld::SKUS),
            );

            return;
        }

        $result = ($number - self::SETS) % self::PUSH_RESULTS;
        $world->sync(
            full: $number > self::LAST_WITHOUT_FULL_SYNC,
            replies: [$replies[$result % self::REPLIES], $replies[\intdiv($result, self::REPLIES) % self::REPLIES]],
            workerDies: $workerMayDie && $result >= self::REPLIES * self::REPLIES,
        );
    }
}

<?php

declare(strict_types=1);

namespace Tests\Advanced\OrderSync;

use App\Application\QuickBooks\OrderSync\DTOs\OrderChunkRunDTO;
use App\Application\QuickBooks\OrderSync\DTOs\OrderSyncChunkDTO;
use App\Application\QuickBooks\OrderSync\Enums\OrderSyncTrigger;

enum StepAction: string
{
    public const string REALM = '9130000000000001';

    case ScheduledRun = 'scheduled run';
    case RangeRun = 'date range run';
    case RetriedScheduledRun = 'retried scheduled run';
    case RetriedForcedRun = 'retried forced run';
    case LastScheduledRetry = 'last retry of a scheduled run';
    case LastForcedRetry = 'last retry of a forced run';
    case ForcedRun = 'forced run';
    case ShortWait = 'two minutes pass';
    case WaitPastDeadline = 'thirteen minutes pass, which ends a run but not its lease';
    case WaitPastLease = 'fifteen minutes pass, which ends every lease';
    case CancelOrder = 'cancel the order';
    case SwitchItem = 'remove the item from QuickBooks, or restore it';

    /**
     * intentional: a retry of a forced run is automatic too: the queue repeats it, only for orders it had sent nothing for.
     *
     * @return list<self>
     */
    public static function withoutForcedRuns(): array
    {
        return \array_values(\array_filter(self::cases(), static fn(self $action): bool => $action !== self::ForcedRun));
    }

    /**
     * @param non-empty-list<int> $references
     */
    public function chunkRun(array $references): ?OrderChunkRunDTO
    {
        return match ($this) {
            self::ScheduledRun => self::run($references, OrderSyncTrigger::Schedule, false, 1),
            self::RangeRun => self::run($references, OrderSyncTrigger::Range, false, 1),
            self::RetriedScheduledRun => self::run($references, OrderSyncTrigger::Schedule, false, 2),
            self::RetriedForcedRun => self::run($references, OrderSyncTrigger::Manual, true, 2),
            self::LastScheduledRetry => self::run($references, OrderSyncTrigger::Schedule, false, OrderChunkRunDTO::MAX_ATTEMPTS),
            self::LastForcedRetry => self::run($references, OrderSyncTrigger::Manual, true, OrderChunkRunDTO::MAX_ATTEMPTS),
            self::ForcedRun => self::run($references, OrderSyncTrigger::Manual, true, 1),
            self::ShortWait, self::WaitPastDeadline, self::WaitPastLease, self::CancelOrder, self::SwitchItem => null,
        };
    }

    public function secondsPassed(): int
    {
        return match ($this) {
            self::ShortWait => 120,
            self::WaitPastDeadline => 780,
            self::WaitPastLease => InMemoryOrderSyncTable::LEASE_SECONDS,
            self::ScheduledRun, self::RangeRun, self::RetriedScheduledRun, self::RetriedForcedRun, self::LastScheduledRetry,
            self::LastForcedRetry, self::ForcedRun, self::CancelOrder, self::SwitchItem => 0,
        };
    }

    /**
     * @param non-empty-list<int> $references
     */
    private static function run(array $references, OrderSyncTrigger $trigger, bool $forceRetry, int $attempt): OrderChunkRunDTO
    {
        return new OrderChunkRunDTO(new OrderSyncChunkDTO(self::REALM, $references, $forceRetry, $trigger, null), $attempt);
    }
}

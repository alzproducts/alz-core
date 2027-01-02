<?php

declare(strict_types=1);

namespace Tests\Advanced\SyncRuns;

/**
 * A call one worker makes to the run table or the queue.
 */
enum RunCall: string
{
    case RecordRun = 'record the run';

    case AddOpenJob = 'add an open job';

    case RemoveOpenJob = 'remove an open job';

    case MarkStarted = 'mark the run started';

    case EndJob = 'end the job';

    case EndRangeJob = 'end the range job';

    case AddCounts = 'add counts';

    case FailRequest = 'fail the request';

    case PushJob = 'push a job';

    case PushWaitingCopy = 'push the copy that waits for a slot';

    /**
     * Whether the worker's own job is no longer one of the run's open jobs once this call lands.
     */
    public function settlesTheJob(): bool
    {
        return match ($this) {
            self::EndJob, self::EndRangeJob, self::PushWaitingCopy => true,
            self::RecordRun, self::AddOpenJob, self::RemoveOpenJob, self::MarkStarted, self::AddCounts, self::FailRequest, self::PushJob => false,
        };
    }
}

<?php

declare(strict_types=1);

namespace Tests\Advanced\SyncRuns;

/**
 * The worker deaths left out of every history until the bug each one meets is fixed.
 */
final class KnownBugs
{
    /** The run stays open: a job was counted as open and never queued. */
    private const array DEATHS_BEFORE_A_COUNTED_PUSH = [
        'COR-643' => [[RunCall::AddOpenJob, CallStop::DiesAfter], [RunCall::PushJob, CallStop::DiesBefore]],
    ];

    /** The run ends early: a job that ended, or handed over to its waiting copy, ends again in place of another job. */
    private const array DEATHS_AFTER_THE_JOB_SETTLED = [
        'COR-642' => [
            [RunCall::EndJob, CallStop::DiesAfter],
            [RunCall::EndRangeJob, CallStop::DiesAfter],
            [RunCall::PushWaitingCopy, CallStop::DiesAfter],
        ],
    ];

    public static function meets(RunCall $call, CallStop $stop, int $otherJobsLeft): bool
    {
        $death = [$call, $stop];

        return \in_array($death, self::DEATHS_BEFORE_A_COUNTED_PUSH['COR-643'], true)
            || ($otherJobsLeft > 0 && \in_array($death, self::DEATHS_AFTER_THE_JOB_SETTLED['COR-642'], true));
    }
}

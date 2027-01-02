<?php

declare(strict_types=1);

namespace Tests\Advanced\SyncRuns;

/**
 * The cases the suite leaves out until the bug each one meets is fixed: worker deaths that no history plays, and a chunk whose
 * orders go unchecked.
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

    /** The run ends with too few orders counted: a chunk stops before any of its orders reaches an outcome. */
    private const array CHUNK_LEFT_UNCOUNTED = ['COR-644' => ChunkFate::TokenIsRejected];

    public static function leavesOrdersUncounted(ChunkFate $fate): bool
    {
        return $fate === self::CHUNK_LEFT_UNCOUNTED['COR-644'];
    }

    public static function meets(RunCall $call, CallStop $stop, int $otherJobsLeft): bool
    {
        $death = [$call, $stop];

        return \in_array($death, self::DEATHS_BEFORE_A_COUNTED_PUSH['COR-643'], true)
            || ($otherJobsLeft > 0 && \in_array($death, self::DEATHS_AFTER_THE_JOB_SETTLED['COR-642'], true));
    }
}

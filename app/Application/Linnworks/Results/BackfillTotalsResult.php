<?php

declare(strict_types=1);

namespace App\Application\Linnworks\Results;

use App\Application\Results\SaveManyResult;
use App\Application\Results\SyncResult;

/**
 * @internal
 */
final class BackfillTotalsResult
{
    /** @var int<0, max> */
    private int $fetched = 0;

    /** @var int<0, max> */
    private int $saved = 0;

    /** @var int<0, max> */
    private int $failed = 0;

    /** @var list<int|string> */
    private array $failedReferences = [];

    /**
     * @param int<0, max> $count
     */
    public function addFetched(int $count): void
    {
        $this->fetched += $count;
    }

    public function accumulateFlush(SaveManyResult $result): void
    {
        $this->saved += $result->succeeded;
        $this->failed += $result->failed;
        \array_push($this->failedReferences, ...$result->failedReferences);
    }

    public function toSyncResult(): SyncResult
    {
        return new SyncResult(
            fetched: $this->fetched,
            saved: $this->saved,
            failed: $this->failed,
            failedReferences: $this->failedReferences,
        );
    }

    /**
     * @return array{fetched: int<0, max>, saved: int<0, max>, failed: int<0, max>}
     */
    public function toLogContext(): array
    {
        return [
            'fetched' => $this->fetched,
            'saved' => $this->saved,
            'failed' => $this->failed,
        ];
    }
}

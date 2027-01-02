<?php

declare(strict_types=1);

namespace Tests\Advanced\SyncRuns;

use App\Application\QuickBooks\OrderSync\DTOs\OrderCatchUpRunDTO;
use App\Application\QuickBooks\OrderSync\DTOs\OrderChunkRunDTO;
use App\Application\QuickBooks\OrderSync\DTOs\OrderRangeRunDTO;

final readonly class WaitingJob
{
    /**
     * @param bool $workerDied the queue hands a job whose worker died straight to its failed() handler, as it runs only once
     * @param bool $isSettled  the worker died once the job had ended, so this is not one of the run's jobs left
     */
    public function __construct(
        public OrderCatchUpRunDTO|OrderChunkRunDTO|OrderRangeRunDTO $run,
        public bool $workerDied = false,
        public bool $isSettled = false,
    ) {}

    /**
     * What a job pushes when it meets this fate: a chunk with no free slot pushes only the copy that waits for one.
     */
    public function pushUnder(ChunkFate $fate): RunCall
    {
        return $fate === ChunkFate::NoFreeSlot && $this->run instanceof OrderChunkRunDTO ? RunCall::PushWaitingCopy : RunCall::PushJob;
    }

    public function runId(): string
    {
        return ($this->run instanceof OrderChunkRunDTO ? $this->run->chunk->runId : $this->run->runId) ?? '';
    }
}

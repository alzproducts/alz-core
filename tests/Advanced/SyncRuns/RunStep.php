<?php

declare(strict_types=1);

namespace Tests\Advanced\SyncRuns;

use App\Application\QuickBooks\OrderSync\DTOs\OrderChunkRunDTO;

/**
 * One thing that happens: a run is asked for, or a queued job runs.
 *
 * @phpstan-import-type StepParts from RunHistory
 */
final readonly class RunStep
{
    /**
     * @param int             $orders        how many orders a requested run holds, or how many more a range job finds
     * @param int             $job           which waiting job runs, counted back from the newest
     * @param int             $attempts      how many times in a row the newest job runs, each meeting the same fates
     * @param list<OrderFate> $orderFates    dealt to the orders of a chunk in turn
     * @param int             $stoppedAt     counts the worker's calls to the run table and the queue from 1; 0 for none
     * @param int             $interruptedAt the call, counted the same way, before which the next step happens; 0 for none
     */
    private function __construct(
        public RunAction $action,
        public int $orders,
        public int $job,
        public int $attempts,
        public ChunkFate $chunkFate,
        public array $orderFates,
        public CallStop $stop,
        public int $stoppedAt,
        public int $interruptedAt,
    ) {}

    /**
     * @param list<StepParts> $steps
     *
     * @return list<self>
     */
    public static function listOf(array $steps): array
    {
        return \array_map(static fn(array $parts): self => self::of($parts), $steps);
    }

    /**
     * @param StepParts $parts
     */
    private static function of(array $parts): self
    {
        return new self(
            RunAction::from($parts['action']),
            $parts['orders'],
            $parts['job'],
            $parts['attempts'],
            ChunkFate::from($parts['chunkFate']),
            \array_map(OrderFate::from(...), $parts['orderFates']),
            CallStop::from($parts['stop']),
            $parts['stoppedAt'],
            $parts['interruptedAt'],
        );
    }

    public static function cleanJob(): self
    {
        return new self(RunAction::RunJob, 0, 0, 1, ChunkFate::ReachesQuickBooks, [], CallStop::None, 0, 0);
    }

    /**
     * @return array<int, OrderFate>
     */
    public function fatesOf(OrderChunkRunDTO $run): array
    {
        $fates = [];
        foreach ($run->chunk->references as $place => $reference) {
            $fates[$reference] = $this->orderFates === [] ? OrderFate::Posts : $this->orderFates[$place % \count($this->orderFates)] ?? OrderFate::Posts;
        }

        return $fates;
    }
}

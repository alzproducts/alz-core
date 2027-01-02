<?php

declare(strict_types=1);

namespace Tests\Advanced\SyncRuns;

use App\Application\QuickBooks\OrderSync\DTOs\OrderCatchUpRunDTO;
use App\Application\QuickBooks\OrderSync\DTOs\OrderChunkRunDTO;
use App\Application\QuickBooks\OrderSync\DTOs\OrderRangeRequestDTO;
use App\Application\QuickBooks\OrderSync\DTOs\OrderRangeRunDTO;
use App\Application\QuickBooks\OrderSync\DTOs\OrderSyncChunkDTO;
use App\Application\QuickBooks\OrderSync\Enums\OrderSyncTrigger;
use App\Domain\Shared\ValueObjects\Deadline;
use App\Domain\ValueObjects\DateRange;
use Closure;
use DateTimeImmutable;
use LogicException;
use Throwable;

/**
 * Plays a history against the real use cases over one run table and one queue, and checks the rule after every step.
 */
final class SyncRunWorld
{
    private const string NOW = '2026-06-02 09:00:00';

    private const string FAR_AHEAD = '2100-01-01';

    private const int REFERENCES_PER_RUN = 1000;

    /** The first break of the rule. Kept and not thrown, as the code under test catches what a step inside a call throws. */
    public private(set) ?string $broken = null;

    private readonly RunTable $table;

    private readonly RunQueue $queue;

    private readonly WorkerBus $bus;

    /** @var array<string, RunLedger> by run id */
    private array $ledgers = [];

    /** @var list<RunStep> */
    private array $upcoming = [];

    private bool $isCatchingUp = false;

    public function __construct(private readonly SyncRunStubs $stubs)
    {
        $this->table = new RunTable();
        $this->queue = new RunQueue();
        $this->bus = new WorkerBus($this->queue);
    }

    /**
     * @param list<RunStep> $steps
     */
    public function play(array $steps): void
    {
        $this->upcoming = $steps;
        while ($this->upcoming !== []) {
            $this->playNext();
        }

        while (! $this->queue->isEmpty()) {
            $this->playStep(RunStep::cleanJob());
        }
    }

    private function playNext(): void
    {
        $step = \array_shift($this->upcoming);
        if ($step !== null) {
            $this->playStep($step);
        }
    }

    private function playStep(RunStep $step): void
    {
        match ($step->action) {
            RunAction::RequestOrders, RunAction::RequestRange => $this->request($step),
            RunAction::CatchUp => $this->catchUp($step),
            RunAction::RunJob => $this->runJobs($step),
        };

        foreach ($this->ledgers as $runId => $ledger) {
            $row = $this->table->find($runId);
            $this->broken ??= $row === null ? null : $ledger->brokenBy($row, $this->queue->jobsOf($runId), $runId);
        }
    }

    private function request(RunStep $step): void
    {
        $isRange = $step->action === RunAction::RequestRange;
        [$runId, $ledger] = $this->openLedger($isRange ? $step->orders : \min($step->orders, OrderSyncChunkDTO::MAX_REFERENCES));
        $references = self::references($runId, $ledger->candidates);
        // intentional: a request has no failed() handler, and nothing written says what ends its run when its process dies.
        $worker = $this->worker($step->stop === CallStop::None ? CallStop::None : CallStop::Fails, $step, $runId);
        $process = new SyncRunProcess($this->stubs, $this->table, $worker, ChunkFate::ReachesQuickBooks, new OrderTables([], $references));
        $now = new DateTimeImmutable(self::NOW);

        $thrown = $this->work($ledger, $worker, static function () use ($isRange, $process, $references, $runId, $now): void {
            if ($isRange) {
                $process->requestRange()->execute(new OrderRangeRequestDTO(DateRange::singleDay($now), false), $runId, $now);
            } elseif ($references !== []) {
                $process->requestOrders()->execute($references, false, $runId, $now);
            }
        });

        if ($worker->wasStopped) {
            $ledger->failUncounted();
        }
        $this->broken ??= $this->brokenRequest($runId, $worker->wasStopped, $thrown);
    }

    private function brokenRequest(string $runId, bool $wasStopped, ?Throwable $thrown): ?string
    {
        return match (true) {
            $wasStopped => $thrown === null ? "The request of {$runId} hid its failure" : null,
            $thrown !== null => "The request of {$runId} threw " . $thrown::class . ": {$thrown->getMessage()}",
            $this->table->find($runId) === null => "{$runId} was never recorded",
            default => null,
        };
    }

    private function catchUp(RunStep $step): void
    {
        // intentional: the job is unique, so the schedule never starts a second one beside it.
        if ($this->isCatchingUp) {
            return;
        }

        $latest = $this->table->latestRow(OrderSyncTrigger::Schedule);
        $isBlocked = $latest !== null && ! $latest->isFinished;
        [$runId, $ledger] = $this->openLedger($step->orders);
        $worker = $this->worker($step->stop, $step, $runId);
        $orders = new OrderTables([], self::references($runId, $step->orders));
        $process = new SyncRunProcess($this->stubs, $this->table, $worker, ChunkFate::ReachesQuickBooks, $orders);

        $this->isCatchingUp = true;
        $this->job(
            new WaitingJob(new OrderCatchUpRunDTO($runId)),
            $ledger,
            $worker,
            $process,
            static fn() => $process->catchUp()->execute($runId, new DateTimeImmutable(self::NOW)),
        );
        $this->isCatchingUp = false;

        $isRecorded = $this->table->find($runId) !== null;
        $this->broken ??= match (true) {
            $isBlocked && $isRecorded => "{$runId} caught up while an earlier catch-up was open",
            $isBlocked, $isRecorded, $worker->wasStopped => null,
            default => "{$runId} was never recorded",
        };
    }

    private function runJobs(RunStep $step): void
    {
        for ($left = $step->attempts; $left > 0; --$left) {
            $job = $this->queue->take($left === $step->attempts ? $step->job : 0);
            if ($job !== null) {
                // intentional: only the last attempt in a row is disturbed, or a chunk would seldom come that far.
                $this->runJob($job, $this->worker($left === 1 ? $step->stop : CallStop::None, $left === 1 ? $step : null, $job->runId()), $step);
            }
        }
    }

    private function runJob(WaitingJob $job, RunWorker $worker, RunStep $step): void
    {
        $runId = $job->runId();
        $ledger = $this->ledgers[$runId] ?? throw new LogicException('Every queued job belongs to a run');
        $run = $job->run;
        $references = [];
        if ($run instanceof OrderRangeRunDTO && ! $job->workerDied) {
            $ledger->addCandidates($step->orders);
            $references = self::references($runId, $ledger->candidates);
        }

        $orders = new OrderTables($run instanceof OrderChunkRunDTO ? $step->fatesOf($run) : [], $references);
        $process = new SyncRunProcess($this->stubs, $this->table, $worker, $step->chunkFate, $orders);
        if ($job->workerDied) {
            $this->failJob($job, $ledger, $worker, $process, new WorkerDiedError('The job has been attempted too many times'));

            return;
        }

        if ($run instanceof OrderChunkRunDTO) {
            $ledger->attempt($run, $step);
        }
        $this->job($job, $ledger, $worker, $process, static fn() => match (true) {
            $run instanceof OrderRangeRunDTO => $process->rangeJob()->execute($run),
            $run instanceof OrderCatchUpRunDTO => throw new LogicException('A catch-up runs as soon as it is queued'),
            $step->chunkFate === ChunkFate::NoFreeSlot => $process->dispatcher->dispatchWaiting($run),
            default => $process->chunkJob()->execute($run, Deadline::at(new DateTimeImmutable(self::FAR_AHEAD))),
        }, $job->pushUnder($step->chunkFate));
    }

    /**
     * @param Closure(): mixed $work
     */
    private function job(WaitingJob $job, RunLedger $ledger, RunWorker $worker, SyncRunProcess $process, Closure $work, RunCall $push = RunCall::PushJob): void
    {
        $thrown = $this->work($ledger, $worker, $work, $push);
        if ($worker->wasStopped && ! $worker->hasSettledJob) {
            $ledger->failUncounted();
        }

        if ($worker->isDead) {
            $this->queue->add(new WaitingJob($job->run, workerDied: true, isSettled: $job->isSettled || $worker->hasSettledJob));
        } elseif ($thrown !== null) {
            $this->broken ??= $ledger->hasFailedJob ? null : "A job of {$job->runId()} threw " . $thrown::class . ": {$thrown->getMessage()}";
            $this->failJob($job, $ledger, $worker, $process, $thrown);
        }
    }

    private function failJob(WaitingJob $job, RunLedger $ledger, RunWorker $worker, SyncRunProcess $process, Throwable $cause): void
    {
        $wasStopped = $worker->wasStopped;
        $thrown = $this->work($ledger, $worker, static fn() => $process->failedHandler()->execute($job->run, $cause), isJobLeft: ! $job->isSettled);
        $this->broken ??= $thrown === null ? null : "The failed() handler of {$job->runId()} threw " . $thrown::class;

        if ($worker->isDead) {
            $this->queue->add(new WaitingJob($job->run, workerDied: true, isSettled: $job->isSettled || $worker->hasSettledJob));
        } elseif ($worker->wasStopped && ! $wasStopped) {
            $ledger->loseEnd();
        }
    }

    /**
     * @param Closure(): mixed $work
     */
    private function work(RunLedger $ledger, RunWorker $worker, Closure $work, RunCall $push = RunCall::PushJob, bool $isJobLeft = true): ?Throwable
    {
        $jobs = $isJobLeft ? 1 : 0;
        $ledger->addWorking($jobs);
        $thrown = $this->bus->run($worker, $push, $work);
        $ledger->addWorking(-$jobs);

        return $thrown;
    }

    private function worker(CallStop $stop, ?RunStep $step, string $runId): RunWorker
    {
        return new RunWorker(
            $stop,
            $step->stoppedAt ?? 0,
            $step->interruptedAt ?? 0,
            $this->playNext(...),
            fn(RunCall $call, CallStop $stop): bool => $this->isLeftOut($call, $stop, $runId),
        );
    }

    private function isLeftOut(RunCall $call, CallStop $stop, string $runId): bool
    {
        $working = $this->ledgers[$runId]->working ?? 0;
        $otherJobsLeft = $this->queue->jobsOf($runId) + $working - ($call === RunCall::PushWaitingCopy ? 0 : 1);

        return KnownBugs::meets($call, $stop, $otherJobsLeft);
    }

    /**
     * @return array{string, RunLedger}
     */
    private function openLedger(int $candidates): array
    {
        $runId = 'run-' . (\count($this->ledgers) + 1);

        return [$runId, $this->ledgers[$runId] = new RunLedger($candidates)];
    }

    /**
     * @return list<int>
     */
    private static function references(string $runId, int $count): array
    {
        $first = self::REFERENCES_PER_RUN * (int) \mb_substr($runId, 4);

        return $count === 0 ? [] : \range($first, $first + $count - 1);
    }
}

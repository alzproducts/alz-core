<?php

declare(strict_types=1);

namespace Tests\Advanced\SyncRuns;

use App\Infrastructure\Jobs\QuickBooks\SyncQuickBooksOrderChunkJob;
use App\Infrastructure\Jobs\QuickBooks\SyncQuickBooksOrderRangeJob;
use Illuminate\Contracts\Bus\Dispatcher;
use LogicException;
use Override;

/**
 * Laravel's job dispatcher as one worker pushes to it.
 */
final readonly class WorkerQueue implements Dispatcher
{
    public function __construct(
        private RunWorker $worker,
        private RunQueue $queue,
        private RunCall $push,
    ) {}

    #[Override]
    public function dispatch(mixed $command): mixed
    {
        if (! $command instanceof SyncQuickBooksOrderChunkJob && ! $command instanceof SyncQuickBooksOrderRangeJob) {
            throw self::unused();
        }

        $this->worker->call($this->push, fn() => $this->queue->add(new WaitingJob($command->run)));

        return null;
    }

    #[Override]
    public function dispatchSync(mixed $command, mixed $handler = null): mixed
    {
        throw self::unused();
    }

    #[Override]
    public function dispatchNow(mixed $command, mixed $handler = null): mixed
    {
        throw self::unused();
    }

    #[Override]
    public function dispatchAfterResponse(mixed $command, mixed $handler = null): void
    {
        throw self::unused();
    }

    /**
     * @param mixed $jobs
     */
    #[Override]
    public function chain(mixed $jobs = null): mixed
    {
        throw self::unused();
    }

    #[Override]
    public function hasCommandHandler(mixed $command): bool
    {
        throw self::unused();
    }

    #[Override]
    public function getCommandHandler(mixed $command): mixed
    {
        throw self::unused();
    }

    /**
     * @param array<mixed> $pipes
     */
    #[Override]
    public function pipeThrough(array $pipes): static
    {
        throw self::unused();
    }

    /**
     * @param array<mixed> $map
     */
    #[Override]
    public function map(array $map): static
    {
        throw self::unused();
    }

    private static function unused(): LogicException
    {
        return new LogicException('A sync run only queues its chunk and range jobs');
    }
}

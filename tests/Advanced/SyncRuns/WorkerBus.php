<?php

declare(strict_types=1);

namespace Tests\Advanced\SyncRuns;

use App\Application\QuickBooks\OrderSync\Exceptions\OrderChunkUnfinishedException;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use Closure;
use Illuminate\Container\Container;
use Illuminate\Contracts\Bus\Dispatcher;

/**
 * Runs one worker's code with its own queue behind Laravel's dispatcher, and puts the interrupted worker's queue back after it.
 */
final readonly class WorkerBus
{
    public function __construct(private RunQueue $queue) {}

    /**
     * @param-immediately-invoked-callable $work
     *
     * @param Closure(): mixed $work
     */
    public function run(RunWorker $worker, RunCall $push, Closure $work): WorkerDiedError|AuthenticationExpiredException|DatabaseOperationFailedException|OrderChunkUnfinishedException|null
    {
        $container = Container::getInstance();
        $outer = $container->bound(Dispatcher::class) ? $container->make(Dispatcher::class) : null;
        $container->instance(Dispatcher::class, new WorkerQueue($worker, $this->queue, $push));
        try {
            $work();

            return null;
        } catch (WorkerDiedError|AuthenticationExpiredException|DatabaseOperationFailedException|OrderChunkUnfinishedException $thrown) {
            return $thrown;
        } finally {
            if ($outer === null) {
                $container->forgetInstance(Dispatcher::class);
            } else {
                $container->instance(Dispatcher::class, $outer);
            }
        }
    }
}

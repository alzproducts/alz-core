<?php

declare(strict_types=1);

namespace Tests\Support\WorkerMemory;

use Pest\Plugins\Parallel;
use PHPUnit\Runner\Extension\Extension;
use PHPUnit\Runner\Extension\Facade;
use PHPUnit\Runner\Extension\ParameterCollection;
use PHPUnit\TextUI\Configuration\Configuration;

/**
 * Records each Pest parallel worker's memory to TEST_WORKER_MEMORY_DIR, one JSON line per finished test file
 * and one at shutdown; bin/test-worker-memory prints the figures. Off when the variable is unset and outside
 * parallel workers: the parent process's event facade is already sealed when extensions bootstrap.
 */
final class WorkerMemoryExtension implements Extension
{
    public const string DIRECTORY_VARIABLE = 'TEST_WORKER_MEMORY_DIR';

    public function bootstrap(Configuration $configuration, Facade $facade, ParameterCollection $parameters): void
    {
        $directory = \getenv(self::DIRECTORY_VARIABLE);
        if ($directory === false || $directory === '' || ! Parallel::isWorker()) {
            return;
        }

        $log = WorkerMemoryLog::open($directory);
        $log->recordStart();
        $facade->registerSubscriber(new TestFileFinishedSubscriber($log));
        \register_shutdown_function($log->recordWorkerPeak(...));
    }
}

<?php

declare(strict_types=1);

namespace Tests\Support\WorkerMemory;

use PHPUnit\Event\TestSuite\Finished;
use PHPUnit\Event\TestSuite\FinishedSubscriber;
use PHPUnit\Event\TestSuite\TestSuiteForTestClass;

final readonly class TestFileFinishedSubscriber implements FinishedSubscriber
{
    public function __construct(private WorkerMemoryLog $log) {}

    public function notify(Finished $event): void
    {
        $suite = $event->testSuite();
        if ($suite instanceof TestSuiteForTestClass) {
            $this->log->recordTestFile($suite->file());
        }
    }
}

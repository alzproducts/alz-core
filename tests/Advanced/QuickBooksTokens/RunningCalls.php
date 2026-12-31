<?php

declare(strict_types=1);

namespace Tests\Advanced\QuickBooksTokens;

use LogicException;

/**
 * The calls under way, newest last: a call that waits for the lock lets another one finish first.
 */
final class RunningCalls
{
    /** @var list<RunningCall> */
    private array $calls = [];

    public function begin(RunningCall $call): void
    {
        $this->calls[] = $call;
    }

    public function end(): void
    {
        \array_pop($this->calls);
    }

    public function current(): RunningCall
    {
        return \array_last($this->calls) ?? throw new LogicException('No call is under way');
    }
}

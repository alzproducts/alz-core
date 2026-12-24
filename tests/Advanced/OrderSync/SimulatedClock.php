<?php

declare(strict_types=1);

namespace Tests\Advanced\OrderSync;

use DateTimeImmutable;

final class SimulatedClock
{
    // intentional: far ahead of the real clock, which the claim service reads to see whether the run still has time.
    private const string START = '2100-01-04 09:00:00';

    private DateTimeImmutable $now;

    public function __construct()
    {
        $this->now = new DateTimeImmutable(self::START);
    }

    public function now(): DateTimeImmutable
    {
        return $this->now;
    }

    public function in(int $seconds): DateTimeImmutable
    {
        return $this->now->setTimestamp($this->now->getTimestamp() + $seconds);
    }

    public function advance(int $seconds): void
    {
        $this->now = $this->in($seconds);
    }
}

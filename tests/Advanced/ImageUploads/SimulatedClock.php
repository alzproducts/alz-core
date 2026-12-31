<?php

declare(strict_types=1);

namespace Tests\Advanced\ImageUploads;

/**
 * Seconds since the history began. The services read the real clock, so InMemoryImageUploads shows them each attempt as old as it is here.
 */
final class SimulatedClock
{
    public private(set) int $now = 0;

    public function advance(int $seconds): void
    {
        $this->now += $seconds;
    }
}

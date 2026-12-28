<?php

declare(strict_types=1);

namespace Tests\Advanced\ContactForms;

use DateTimeImmutable;

final class SimulatedClock
{
    private int $seconds = 1_800_000_000;

    public function now(): int
    {
        return $this->seconds;
    }

    public function advance(int $seconds): void
    {
        $this->seconds += $seconds;
    }

    public function advanceTo(int $seconds): void
    {
        $this->seconds = \max($this->seconds, $seconds);
    }

    public static function dateAt(int $seconds): DateTimeImmutable
    {
        return new DateTimeImmutable("@{$seconds}");
    }
}

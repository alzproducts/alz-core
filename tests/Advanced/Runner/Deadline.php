<?php

declare(strict_types=1);

namespace Tests\Advanced\Runner;

use Webmozart\Assert\Assert;

final readonly class Deadline
{
    private function __construct(
        private float $endsAt,
    ) {}

    public static function inMinutes(float $minutes): self
    {
        Assert::greaterThan($minutes, 0, 'The time cap must be above zero minutes');

        return new self(self::now() + $minutes * 60);
    }

    public function remainingSeconds(): float
    {
        return \max(0.0, $this->endsAt - self::now());
    }

    public static function now(): float
    {
        return (float) \hrtime(true) / 1e9;
    }
}

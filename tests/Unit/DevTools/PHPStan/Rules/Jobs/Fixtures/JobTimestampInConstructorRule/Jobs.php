<?php

declare(strict_types=1);

namespace App\DevTools\PHPStan\Rules\Jobs\Fixtures\JobTimestampInConstructorRule;

use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;

final class StampsAtDispatch implements ShouldQueue
{
    private DateTimeImmutable $at;

    private int $seconds;

    public function __construct()
    {
        $this->at = CarbonImmutable::now();
        $this->seconds = \time();
    }

    public function handle(): void
    {
        $this->at = new DateTimeImmutable();
    }
}

final class NotQueued
{
    private DateTimeImmutable $at;

    public function __construct()
    {
        $this->at = new DateTimeImmutable();
    }
}

final class TakesTimeAsArgument implements ShouldQueue
{
    public function __construct(private DateTimeImmutable $at = new DateTimeImmutable('2024-01-01')) {}
}

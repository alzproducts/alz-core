<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\Fixtures\JobRequiredMethodsRule;

use DateTimeImmutable;

final class RetriesWithoutBackoff
{
    public int $tries = 3;

    public function failed(): void {}
}

final class RunsOnceWithoutBackoff
{
    public int $tries = 1;

    public function failed(): void {}
}

final class RetriesUntilADeadlineWithoutBackoff
{
    public int $tries = 1;

    public function retryUntil(): DateTimeImmutable
    {
        return new DateTimeImmutable('+1 hour');
    }

    public function failed(): void {}
}

final class RetriesWithBackoff
{
    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60];

    public function failed(): void {}
}

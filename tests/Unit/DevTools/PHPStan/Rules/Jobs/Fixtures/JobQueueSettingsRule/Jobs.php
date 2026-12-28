<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\Fixtures\JobQueueSettingsRule;

use App\Infrastructure\Jobs\AbstractJob;
use App\Infrastructure\Jobs\Enums\RetryProfile;
use DateTimeImmutable;

final class LeavesRetriesToItsProfile extends AbstractJob
{
    public int $timeout = 60;

    public function retryProfile(): RetryProfile
    {
        return RetryProfile::Change;
    }

    public function vendors(): array
    {
        return [];
    }
}

final class SetsTries extends AbstractJob
{
    public int $timeout = 60;

    public int $tries = 3;

    public function retryProfile(): RetryProfile
    {
        return RetryProfile::Change;
    }

    public function vendors(): array
    {
        return [];
    }
}

final class SetsMaxExceptions extends AbstractJob
{
    public int $timeout = 60;

    public ?int $maxExceptions = 3;

    public function retryProfile(): RetryProfile
    {
        return RetryProfile::Change;
    }

    public function vendors(): array
    {
        return [];
    }
}

final class SetsBackoff extends AbstractJob
{
    public int $timeout = 60;

    public array $backoff = [60];

    public function retryProfile(): RetryProfile
    {
        return RetryProfile::Change;
    }

    public function vendors(): array
    {
        return [];
    }
}

final class PromotesTries extends AbstractJob
{
    public int $timeout = 60;

    public function __construct(public int $tries)
    {
        parent::__construct();
    }

    public function retryProfile(): RetryProfile
    {
        return RetryProfile::Change;
    }

    public function vendors(): array
    {
        return [];
    }
}

final class SetsMiddleware extends AbstractJob
{
    public int $timeout = 60;

    public function middleware(): array
    {
        return [];
    }

    public function retryProfile(): RetryProfile
    {
        return RetryProfile::Change;
    }

    public function vendors(): array
    {
        return [];
    }
}

final class SetsRetryUntil extends AbstractJob
{
    public int $timeout = 60;

    public function retryUntil(): ?DateTimeImmutable
    {
        return null;
    }

    public function retryProfile(): RetryProfile
    {
        return RetryProfile::Change;
    }

    public function vendors(): array
    {
        return [];
    }
}

final class HasNoTimeout extends AbstractJob
{
    public function retryProfile(): RetryProfile
    {
        return RetryProfile::Change;
    }

    public function vendors(): array
    {
        return [];
    }
}

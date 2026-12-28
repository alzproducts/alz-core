<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\Enums;

use App\Domain\ContactSubmission\ValueObjects\ActionAttempts;

enum RetryProfile
{
    /** One change or event that nothing queues again. */
    case Change;

    /** A price carried in the job, which a late retry could put back over a newer one. */
    case PriceWrite;

    /** A write that reads the current state when it runs, so a late retry is still right. */
    case CurrentState;

    /** A short job whose next run repeats the work. */
    case Frequent;

    /** A long or occasional import. */
    case Import;

    /** A run that must never repeat itself. */
    case Once;

    /** A claimed customer action, which counts its own attempts. */
    case ClaimedAction;

    /**
     * @return int 0 when the window and the failure limit decide instead
     */
    public function tries(): int
    {
        return match ($this) {
            self::Once => 1,
            self::ClaimedAction => ActionAttempts::LIMIT,
            self::Change, self::PriceWrite, self::CurrentState, self::Frequent, self::Import => 0,
        };
    }

    /**
     * @return int|null null when only the end of the window fails the job
     */
    public function maxFailures(): ?int
    {
        return match ($this) {
            self::Change, self::PriceWrite => 4,
            self::CurrentState => null,
            self::Frequent => 2,
            self::Import => 3,
            self::Once => 1,
            self::ClaimedAction => ActionAttempts::LIMIT,
        };
    }

    /**
     * @return list<int> seconds before each retry; the last one repeats
     */
    public function delays(): array
    {
        return match ($this) {
            self::Change => [30, 60, 300],
            self::PriceWrite, self::CurrentState => [60, 300, 1200],
            self::Frequent => [30],
            self::Import => [60, 300],
            self::Once => [],
            self::ClaimedAction => ActionAttempts::RETRY_DELAYS,
        };
    }

    /**
     * @return int|null seconds after queueing in which the job may still run
     */
    public function windowSeconds(): ?int
    {
        return match ($this) {
            self::Change => 4 * 3600,
            self::PriceWrite, self::CurrentState => 2 * 3600,
            self::Frequent => 45 * 60,
            self::Import => 24 * 3600,
            self::Once => null,
            self::ClaimedAction => 14 * 3600,
        };
    }
}

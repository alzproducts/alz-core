<?php

declare(strict_types=1);

namespace App\Domain\ContactSubmission\ValueObjects;

use Webmozart\Assert\Assert;

final readonly class ActionAttempts
{
    public const int LIMIT = 5;

    /** @var list<int> Seconds to wait after each failed attempt but the last */
    public const array RETRY_DELAYS = [60, 300, 3600, 43200];

    public function __construct(public int $count)
    {
        Assert::positiveInteger($count, 'Action attempt count must be at least 1');
    }

    public function retryDelay(?int $retryAfter): int
    {
        return $retryAfter ?? self::RETRY_DELAYS[$this->count - 1] ?? self::RETRY_DELAYS[self::LIMIT - 2];
    }

    public function isPastLimit(): bool
    {
        return $this->count > self::LIMIT;
    }

    public function isLast(): bool
    {
        return $this->count === self::LIMIT;
    }
}

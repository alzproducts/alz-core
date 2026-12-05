<?php

declare(strict_types=1);

namespace App\Domain\ContactSubmission\ValueObjects;

use Webmozart\Assert\Assert;

final readonly class ActionAttempts
{
    public const int LIMIT = 5;

    public function __construct(public int $count)
    {
        Assert::positiveInteger($count, 'Action attempt count must be at least 1');
    }

    public function retryDelay(?int $retryAfter): int
    {
        return $retryAfter ?? match ($this->count) {
            1 => 60,
            2 => 300,
            3 => 3600,
            default => 43200,
        };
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

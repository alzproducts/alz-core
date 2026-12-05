<?php

declare(strict_types=1);

namespace App\Application\Results;

final readonly class SaveManyResult
{
    /**
     * @param int<0, max> $succeeded
     * @param int<0, max> $failed
     * @param list<int|string> $failedReferences
     */
    public function __construct(
        public int $succeeded,
        public int $failed,
        public array $failedReferences = [],
    ) {}

    public function hasFailures(): bool
    {
        return $this->failed > 0;
    }

    public function allSucceeded(): bool
    {
        return $this->failed === 0;
    }

    public function total(): int
    {
        return $this->succeeded + $this->failed;
    }

    /**
     * @param int<0, max> $count
     */
    public static function success(int $count): self
    {
        return new self(succeeded: $count, failed: 0);
    }

    /**
     * @param list<int|string> $failedReferences
     */
    public static function failure(array $failedReferences): self
    {
        return new self(
            succeeded: 0,
            failed: \count($failedReferences),
            failedReferences: $failedReferences,
        );
    }
}

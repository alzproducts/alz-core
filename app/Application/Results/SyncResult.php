<?php

declare(strict_types=1);

namespace App\Application\Results;

use DateTimeImmutable;

final readonly class SyncResult
{
    /**
     * @param int<0, max> $fetched
     * @param int<0, max> $saved
     * @param int<0, max> $failed
     * @param DateTimeImmutable|null $latestLastUpdated
     * @param list<int|string> $failedReferences
     */
    public function __construct(
        public int $fetched,
        public int $saved,
        public int $failed,
        public ?DateTimeImmutable $latestLastUpdated = null,
        public array $failedReferences = [],
    ) {}

    public function hasFailures(): bool
    {
        return $this->failed > 0;
    }

    public function allSaved(): bool
    {
        return $this->failed === 0 && $this->fetched === $this->saved;
    }

    public function isEmpty(): bool
    {
        return $this->fetched === 0;
    }

    public static function empty(): self
    {
        return new self(fetched: 0, saved: 0, failed: 0);
    }
}

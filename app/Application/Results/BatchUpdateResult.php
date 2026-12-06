<?php

declare(strict_types=1);

namespace App\Application\Results;

/**
 * @template TIdentifier of string|int
 */
final readonly class BatchUpdateResult
{
    /**
     * @param int<0, max> $total
     * @param int<0, max> $succeeded
     * @param list<array{identifier: TIdentifier, error: string}> $permanentFailures
     * @param list<array{identifier: TIdentifier, error: string}> $temporaryFailures
     */
    public function __construct(
        public int $total,
        public int $succeeded,
        public array $permanentFailures = [],
        public array $temporaryFailures = [],
    ) {}

    /**
     * @return int<0, max>
     */
    public function failed(): int
    {
        return \count($this->permanentFailures) + \count($this->temporaryFailures);
    }

    public function hasFailures(): bool
    {
        return $this->permanentFailures !== [] || $this->temporaryFailures !== [];
    }

    public function hasRetryableFailures(): bool
    {
        return $this->temporaryFailures !== [];
    }

    public function allSucceeded(): bool
    {
        return !$this->hasFailures();
    }

    public function allFailed(): bool
    {
        return $this->succeeded === 0 && $this->total > 0;
    }

    public function isPartialSuccess(): bool
    {
        return $this->succeeded > 0 && $this->hasFailures();
    }

    /**
     * @return list<TIdentifier>
     */
    public function getRetryableIdentifiers(): array
    {
        return \array_column($this->temporaryFailures, 'identifier');
    }

    /**
     * @return list<array{identifier: TIdentifier, error: string, retryable: bool}>
     */
    public function getAllFailures(): array
    {
        $permanent = \array_map(
            static fn(array $f): array => [...$f, 'retryable' => false],
            $this->permanentFailures,
        );
        $temporary = \array_map(
            static fn(array $f): array => [...$f, 'retryable' => true],
            $this->temporaryFailures,
        );

        return [...$permanent, ...$temporary];
    }

    /**
     * @return self<string|int>
     */
    public static function empty(): self
    {
        return new self(
            total: 0,
            succeeded: 0,
        );
    }
}

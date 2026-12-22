<?php

declare(strict_types=1);

namespace Tests\Advanced\Runner;

final readonly class SuiteOutcome
{
    /**
     * @param array<string, mixed> $figures the engine's own fields: cases, properties and results, or mutants, score and survivors
     * @param list<SuiteFailure> $failures
     */
    public function __construct(
        public SuiteStatus $status,
        public string $reason = '',
        public array $figures = [],
        public array $failures = [],
    ) {}

    public static function notFinished(string $reason): self
    {
        return new self(SuiteStatus::NotFinished, $reason);
    }

    public static function errored(string $reason): self
    {
        return new self(SuiteStatus::Errored, $reason);
    }
}

<?php

declare(strict_types=1);

namespace Tests\Advanced\Runner;

final readonly class PropertySuiteRunner
{
    public function __construct(
        private PropertyProcess $process,
    ) {}

    public function run(PropertySuite $suite, int $seed): SuiteOutcome
    {
        $run = $this->process->run($suite, $seed, $suite->cases);
        [$status, $reason] = self::judge($run);

        return new SuiteOutcome(
            $status,
            $reason,
            [
                'cases' => $suite->cases,
                'properties' => \count($run->properties),
                'results' => \array_map(static fn(PropertyResult $property): array => $property->toArray(), $run->properties),
            ],
            \array_map(fn(PropertyResult $property): SuiteFailure => $this->replay($suite, $property), $run->failed()),
        );
    }

    /**
     * @return array{SuiteStatus, string}
     */
    private static function judge(PropertyProcessResult $run): array
    {
        return match (true) {
            $run->exitCode === null => [SuiteStatus::NotFinished, 'cut by the time cap'],
            $run->properties === [] => [SuiteStatus::Errored, "matched no property test (exit {$run->exitCode}); see the log"],
            $run->failed() !== [] => [SuiteStatus::Failed, $run->finished ? '' : "the test process died (exit {$run->exitCode}), so some properties have no result; see the log"],
            $run->exitCode !== 0 => [SuiteStatus::Errored, "every recorded property held, but the test process exited {$run->exitCode}; see the log"],
            default => [SuiteStatus::Passed, ''],
        };
    }

    private function replay(PropertySuite $suite, PropertyResult $property): SuiteFailure
    {
        $replayed = $this->process->run($suite, $property->seed, $property->cases, $property->name);
        $again = $replayed->failed()[0] ?? null;

        [$status, $reason] = match (true) {
            $property->input === null => [ReplayStatus::NotReplayed, 'the property failed without a failing input'],
            $replayed->exitCode === null => [ReplayStatus::NotReplayed, 'cut by the time cap'],
            $again === null => [ReplayStatus::NotReproduced, 'the property did not fail again'],
            $again->input !== $property->input => [ReplayStatus::NotReproduced, 'it failed again on another input: ' . ($again->input ?? 'none recorded')],
            default => [ReplayStatus::Reproduced, ''],
        };

        return new SuiteFailure("{$suite->id}/{$property->name}", (string) $property->failure, $status, $reason, $property);
    }
}

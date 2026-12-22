<?php

declare(strict_types=1);

namespace Tests\Advanced\Runner;

final readonly class MutationSuiteRunner
{
    public function __construct(
        private LimitedCommand $command,
        private string $runDirectory,
    ) {}

    public function run(MutationSuite $suite): SuiteOutcome
    {
        $log = "{$this->runDirectory}/{$suite->id}.log";
        $driverExit = $this->command->run(['bin/ensure-coverage-driver'], [], $log);
        $exitCode = $driverExit === 0 ? $this->command->run(['make', $suite->makeTarget], [], $log) : $driverExit;

        return self::outcome($suite->id, $exitCode, \is_file($log) ? (string) \file_get_contents($log) : '');
    }

    /**
     * @param int|null $exitCode null when the time cap cut the run
     */
    public static function outcome(string $suiteId, ?int $exitCode, string $output): SuiteOutcome
    {
        if ($exitCode === null) {
            return SuiteOutcome::notFinished('cut by the time cap');
        }

        $report = MutationReport::fromOutput($output);
        if ($report === null || ($exitCode !== 0 && $report->belowMinimum === '')) {
            return SuiteOutcome::errored("the mutation run exited {$exitCode} without a usable score; see the log");
        }

        return new SuiteOutcome(
            $exitCode === 0 ? SuiteStatus::Passed : SuiteStatus::Failed,
            figures: ['mutants' => $report->mutants, 'score' => $report->score, 'survivors' => $report->survivors],
            failures: $exitCode === 0 ? [] : [
                new SuiteFailure($suiteId, $report->belowMinimum, ReplayStatus::NotReplayed, 'a mutation score has no seed to replay'),
            ],
        );
    }
}

<?php

declare(strict_types=1);

namespace Tests\Advanced\Runner;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Symfony\Component\Process\Process;

/**
 * Runs suites one at a time inside the cap and writes the results file, in the format
 * ~/.agents/skills/weekly-advanced-tests/scripts/advanced-run prints with its format verb.
 */
final readonly class AdvancedTestRun
{
    public const string RESULTS_FILE = 'results.json';

    private const int FORMAT_VERSION = 1;

    private LimitedCommand $command;

    private Deadline $deadline;

    /**
     * @param bool $plantedBug the suites are not the repo's own, so the results are never published
     */
    public function __construct(
        private string $root,
        private string $directory,
        private float $capMinutes,
        private bool $plantedBug,
    ) {
        $this->deadline = Deadline::inMinutes($capMinutes);
        $this->command = new LimitedCommand($root, $this->deadline);
    }

    /**
     * @param non-empty-list<PropertySuite|MutationSuite> $suites
     *
     * @return bool whether every suite passed
     */
    public function run(array $suites, int $seed): bool
    {
        $startedAt = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $started = Deadline::now();
        $commit = $this->commit();
        $rows = [];
        $failures = [];
        $passed = true;

        foreach ($suites as $suite) {
            $suiteStarted = Deadline::now();
            $outcome = $this->runSuite($suite, $seed);
            $rows[] = $this->row($suite, $outcome, Deadline::now() - $suiteStarted);
            $failures = [...$failures, ...\array_map(static fn(SuiteFailure $failure): array => $failure->toArray($suite->id), $outcome->failures)];
            $passed = $passed && $outcome->status === SuiteStatus::Passed;
            \fwrite(STDOUT, "{$suite->id}: {$outcome->status->value}" . ($outcome->reason === '' ? '' : " ({$outcome->reason})") . "\n");
        }

        JsonFile::write($this->directory . '/' . self::RESULTS_FILE, [
            'version' => self::FORMAT_VERSION,
            'startedAt' => $startedAt->format(DateTimeInterface::ATOM),
            'commit' => $commit,
            'seed' => $seed,
            'capMinutes' => $this->capMinutes,
            'durationSeconds' => \round(Deadline::now() - $started, 2),
            'plantedBug' => $this->plantedBug,
            'suites' => $rows,
            'failures' => $failures,
        ]);

        return $passed;
    }

    private function runSuite(PropertySuite|MutationSuite $suite, int $seed): SuiteOutcome
    {
        $this->removeEarlierLog($suite->id);
        if ($this->deadline->remainingSeconds() <= 0.0) {
            return SuiteOutcome::notFinished('the time cap was reached before it started');
        }

        return $suite instanceof PropertySuite
            ? new PropertySuiteRunner(new PropertyProcess($this->command, $this->directory))->run($suite, $seed)
            : new MutationSuiteRunner($this->command, $this->directory)->run($suite);
    }

    /**
     * @return array<string, mixed>
     */
    private function row(PropertySuite|MutationSuite $suite, SuiteOutcome $outcome, float $seconds): array
    {
        $log = $this->logFile($suite->id);

        return [
            'id' => $suite->id,
            'type' => $suite->type,
            'status' => $outcome->status->value,
            ...($outcome->reason === '' ? [] : ['reason' => $outcome->reason]),
            'durationSeconds' => \round($seconds, 2),
            ...$outcome->figures,
            ...(\is_file($log) ? ['logFile' => $log] : []),
        ];
    }

    /**
     * A mutation score is read from the log, so a log left by an earlier run would give that run's score.
     */
    private function removeEarlierLog(string $suiteId): void
    {
        $log = $this->logFile($suiteId);
        if (\is_file($log)) {
            \unlink($log);
        }
    }

    private function logFile(string $suiteId): string
    {
        return "{$this->directory}/{$suiteId}.log";
    }

    private function commit(): string
    {
        return \mb_trim(new Process(['git', 'rev-parse', 'HEAD'], $this->root)->mustRun()->getOutput());
    }
}

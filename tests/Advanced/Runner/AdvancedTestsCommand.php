<?php

declare(strict_types=1);

namespace Tests\Advanced\Runner;

use InvalidArgumentException;
use Webmozart\Assert\Assert;

/**
 * bin/advanced-tests: the command ADVANCED_TESTS_COMMAND names for the weekly run.
 */
final readonly class AdvancedTestsCommand
{
    public const string SUITES_DIRECTORY = 'tests/Advanced/suites';

    private const string USAGE = <<<'TEXT'
        Runs alz-core's advanced tests, which no normal test gate runs.

        usage: bin/advanced-tests list
               bin/advanced-tests run [<suite id>...] [--cap-minutes=N] [--seed=N] [--output-dir=DIR]
               bin/advanced-tests replay --suite=ID --test=NAME --seed=N --cases=N [--output-dir=DIR]

        run exits 0 only when every suite passed, and prints the results file's path. The cap can only be lowered.
        replay runs one property again on the same inputs, and exits 1 when it fails.
        Every verb takes --suites-dir=DIR, for a self-check on suites that are not the repo's own.

        TEXT;

    private const int PASSED = 0;

    private const int NOT_PASSED = 1;

    private const int USAGE_ERROR = 2;

    public function __construct(
        private string $root,
    ) {}

    /**
     * @param list<string> $arguments
     */
    public function run(array $arguments): int
    {
        try {
            $verb = $arguments[0] ?? '';
            $call = CommandArguments::parse(\array_slice($arguments, 1));

            return match ($verb) {
                'list' => $this->list($call),
                'run' => $this->runSuites($call),
                'replay' => $this->replay($call),
                default => throw new InvalidArgumentException($verb === '' ? 'No verb given' : "Unknown verb: {$verb}"),
            };
        } catch (InvalidArgumentException $refusal) {
            \fwrite(STDERR, "error: {$refusal->getMessage()}\n\n" . self::USAGE);

            return self::USAGE_ERROR;
        }
    }

    private function list(CommandArguments $call): int
    {
        $call->allow('suites-dir');
        foreach ($this->catalogue($call)->select($call->positional) as $suite) {
            $size = $suite instanceof PropertySuite ? "{$suite->cases} cases" : "make {$suite->makeTarget}";
            \fwrite(STDOUT, \sprintf("%-24s %-16s %s\n", $suite->id, $suite->type, $size));
        }

        return self::PASSED;
    }

    private function runSuites(CommandArguments $call): int
    {
        self::removeEarlierResults($call->text('output-dir'));
        $call->allow('suites-dir', 'output-dir', 'cap-minutes', 'seed');
        $directory = $this->runDirectory($call);
        \fwrite(STDOUT, "results: {$directory}/" . AdvancedTestRun::RESULTS_FILE . "\n");

        $suites = $this->catalogue($call)->select($call->positional);
        $seed = $call->wholeNumber('seed') ?? \random_int(1, 0x7FFFFFFF);
        Assert::positiveInteger($seed, '--seed must be above zero');
        $run = new AdvancedTestRun($this->root, $directory, self::capMinutes($call), $call->text('suites-dir') !== null);

        return $run->run($suites, $seed) ? self::PASSED : self::NOT_PASSED;
    }

    private function replay(CommandArguments $call): int
    {
        $call->allow('suites-dir', 'output-dir', 'suite', 'test', 'seed', 'cases');
        $suite = $this->catalogue($call)->select([$call->required('suite')])[0];
        Assert::isInstanceOf($suite, PropertySuite::class, 'Only a property suite can be replayed');

        $test = $call->required('test');
        $seed = $call->wholeNumber('seed');
        $cases = $call->wholeNumber('cases');
        Assert::positiveInteger($seed, '--seed is required');
        Assert::positiveInteger($cases, '--cases is required');
        $process = new PropertyProcess(new LimitedCommand($this->root, Deadline::inMinutes(RunLimits::CAP_MINUTES)), $this->runDirectory($call));
        $result = $process->run($suite, $seed, $cases, $test)->properties[0] ?? null;
        Assert::notNull($result, "Suite {$suite->id} left no result for {$test}");

        \fwrite(STDOUT, $result->failure === null
            ? "verdict: 0 failures\n"
            : "verdict: 1 failure\ninput: " . ($result->input ?? 'none recorded') . "\nmessage: {$result->failure}\n");

        return $result->failure === null ? self::PASSED : self::NOT_PASSED;
    }

    private function catalogue(CommandArguments $call): SuiteCatalogue
    {
        return SuiteCatalogue::fromDirectory($call->text('suites-dir') ?? $this->root . '/' . self::SUITES_DIRECTORY);
    }

    private static function capMinutes(CommandArguments $call): float
    {
        $cap = $call->text('cap-minutes') ?? (string) RunLimits::CAP_MINUTES;
        Assert::numeric($cap, 'The time cap must be a number of minutes');
        Assert::lessThanEq((float) $cap, RunLimits::CAP_MINUTES, 'The time cap can only be lowered, from ' . RunLimits::CAP_MINUTES . ' minutes');

        return (float) $cap;
    }

    private function runDirectory(CommandArguments $call): string
    {
        $directory = $call->text('output-dir') ?? "{$this->root}/build/advanced-tests/" . \gmdate('Ymd\THis\Z') . '-' . \getmypid();
        if (! \is_dir($directory)) {
            \mkdir($directory, 0o777, true);
        }

        return (string) \realpath($directory);
    }

    /**
     * Done before anything can stop the run, so a run that ends early leaves nothing that reads as a pass.
     */
    private static function removeEarlierResults(?string $directory): void
    {
        if ($directory === null) {
            return;
        }

        $results = $directory . '/' . AdvancedTestRun::RESULTS_FILE;
        if (\is_file($results)) {
            \unlink($results);
        }
    }
}

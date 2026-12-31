<?php

declare(strict_types=1);

namespace Tests\Unit\DevTools\AdvancedTests;

use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

// intentional: grouped because the verify test image ships no bin/.
#[CoversNothing]
#[Group('repo-static')]
final class AdvancedTestsCommandTest extends TestCase
{
    private const string FIXTURES = 'tests/Fixtures/AdvancedTests';

    private const string PLANTED = 'PlantedProperties::every_number_is_below_137';

    private const string SMALLEST_FAILING_INPUT = '[137]';

    private string $directory = '';

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = \sys_get_temp_dir() . '/advanced-tests-' . \bin2hex(\random_bytes(6));
        \mkdir($this->directory);
    }

    #[Override]
    protected function tearDown(): void
    {
        new Process(['rm', '-rf', $this->directory])->mustRun();
        parent::tearDown();
    }

    #[Test]
    public function run_reports_a_planted_failure_with_its_seed_and_case_count(): void
    {
        $run = $this->runSuites('planted', '--seed=4242');
        $results = $this->results();

        self::assertSame(1, $run->getExitCode(), $run->getErrorOutput());
        self::assertStringContainsString("results: {$this->directory}/results.json\n", $run->getOutput());
        self::assertSame(['failed'], \array_column($results['suites'], 'status'));
        self::assertTrue($results['plantedBug']);
        self::assertCount(1, $results['failures']);
        self::assertSame(
            [
                'key' => 'planted/' . self::PLANTED,
                'suite' => 'planted',
                'test' => self::PLANTED,
                'seed' => 4242,
                'cases' => 200,
                'input' => self::SMALLEST_FAILING_INPUT,
                'replay' => ['status' => 'reproduced'],
            ],
            \array_diff_key($results['failures'][0], ['message' => true]),
        );
    }

    #[Test]
    public function replay_gives_the_same_failing_input(): void
    {
        $this->runSuites('planted', '--seed=99');
        $failure = $this->results()['failures'][0];

        $replay = $this->replay(self::PLANTED, $failure['seed'], $failure['cases']);
        $passing = $this->replay('PlantedProperties::every_number_is_whole', $failure['seed'], $failure['cases']);

        self::assertSame(1, $replay->getExitCode(), $replay->getErrorOutput());
        self::assertStringContainsString("input: {$failure['input']}\n", $replay->getOutput());
        self::assertSame(0, $passing->getExitCode(), $passing->getErrorOutput());
        self::assertStringStartsWith('verdict: 0 failures', $passing->getOutput());
    }

    #[Test]
    public function suite_cut_by_the_time_cap_is_not_finished(): void
    {
        $run = $this->runSuites('slow', '--cap-minutes=0.1');

        self::assertSame(1, $run->getExitCode(), $run->getErrorOutput());
        self::assertSame(
            [
                ['slow', 'not-finished', 'cut by the time cap'],
                ['after-slow', 'not-finished', 'the time cap was reached before it started'],
            ],
            \array_map(static fn(array $suite): array => [$suite['id'], $suite['status'], $suite['reason']], $this->results()['suites']),
        );
    }

    #[Test]
    public function suite_that_matches_no_tests_is_an_error(): void
    {
        \file_put_contents($this->directory . '/results.json', '{"suites":[{"id":"no-tests","status":"passed"}]}');

        $run = $this->runSuites('no-tests');

        self::assertSame(1, $run->getExitCode(), $run->getErrorOutput());
        self::assertSame(['errored'], \array_column($this->results()['suites'], 'status'));
    }

    #[Test]
    public function a_suite_whose_process_dies_says_so_and_the_next_suite_still_runs(): void
    {
        $run = $this->runSuites('dying');
        $suites = $this->results()['suites'];

        self::assertSame(1, $run->getExitCode(), $run->getErrorOutput());
        self::assertSame(['dying', 'after-dying'], \array_column($suites, 'id'));
        self::assertSame(['failed', 'failed'], \array_column($suites, 'status'));
        self::assertSame(['the test process died (exit 137), so some properties have no result; see the log'], \array_column($suites, 'reason'));
    }

    #[Test]
    public function a_suite_log_holds_nothing_of_an_earlier_run(): void
    {
        \file_put_contents($this->directory . '/planted.log', 'mutation canary ok: earlier run');

        $this->runSuites('planted');

        self::assertStringNotContainsString('earlier run', (string) \file_get_contents($this->directory . '/planted.log'));
    }

    #[Test]
    #[TestWith(['no-such-suite', 'No such suite: no-such-suite'])]
    #[TestWith(['--cap=30', 'Unknown option: --cap'])]
    #[TestWith(['--seed=', 'Option without a value: --seed'])]
    public function a_run_that_is_refused_leaves_no_earlier_results_file(string $argument, string $refusal): void
    {
        \file_put_contents($this->directory . '/results.json', '{}');

        $run = $this->runSuites('planted', $argument);

        self::assertSame(2, $run->getExitCode());
        self::assertStringContainsString($refusal, $run->getErrorOutput());
        self::assertFileDoesNotExist($this->directory . '/results.json');
    }

    #[Test]
    public function the_time_cap_can_only_be_lowered(): void
    {
        $run = $this->runSuites('planted', '--cap-minutes=91');

        self::assertSame(2, $run->getExitCode());
        self::assertStringContainsString('The time cap can only be lowered', $run->getErrorOutput());
    }

    private function runSuites(string $suites, string ...$arguments): Process
    {
        return self::command('run', "--output-dir={$this->directory}", "--suites-dir={$this->suitesDirectory($suites)}", ...$arguments);
    }

    private function replay(string $test, int $seed, int $cases): Process
    {
        return self::command('replay', "--output-dir={$this->directory}", "--suites-dir={$this->suitesDirectory('planted')}", '--suite=planted', "--test={$test}", "--seed={$seed}", "--cases={$cases}");
    }

    private function suitesDirectory(string $name): string
    {
        return self::FIXTURES . "/{$name}";
    }

    /**
     * @return array{plantedBug: bool, suites: list<array<string, string>>, failures: list<array{seed: int, cases: int, input: string, ...}>}
     */
    private function results(): array
    {
        /** @var array{plantedBug: bool, suites: list<array<string, string>>, failures: list<array{seed: int, cases: int, input: string, ...}>} */
        return \json_decode((string) \file_get_contents($this->directory . '/results.json'), true, flags: JSON_THROW_ON_ERROR);
    }

    private static function command(string ...$arguments): Process
    {
        $process = new Process([PHP_BINARY, 'bin/advanced-tests', ...$arguments], \dirname(__DIR__, 4), timeout: 120);
        $process->run();

        return $process;
    }
}

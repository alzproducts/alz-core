<?php

declare(strict_types=1);

namespace Tests\Unit\Static;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

// intentional: grouped although it reads no git. The verify test image ships no bin/.
#[CoversNothing]
#[Group('repo-static')]
final class MutationCanaryCheckTest extends TestCase
{
    #[Test]
    public function canary_passes_when_an_untested_mutant_is_reported(): void
    {
        $output = "  \e[90mMutations:\e[39m \e[31;1m3 untested\e[39;22m\e[90m,\e[39m \e[32;1m1 tested\e[39;22m\n";

        $check = $this->check($output);

        self::assertSame(0, $check->getExitCode(), $check->getErrorOutput());
        self::assertStringContainsString('3 untested', $check->getOutput());
    }

    #[Test]
    #[DataProvider('outputsWithNoUntestedMutant')]
    public function canary_fails_when_every_mutant_is_reported_as_tested(string $output): void
    {
        $this->assertRefused($output);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function outputsWithNoUntestedMutant(): array
    {
        return [
            'no untested count' => ["  Mutations: 4 tested\n  Score:     100.00%\n"],
            'a zero untested count' => ["  Mutations: 0 untested, 4 tested\n  Score:     100.00%\n"],
            'only uncovered mutants' => ["  Mutations: 4 uncovered, 0 tested\n  Score:     0.00%\n"],
            'the words outside the summary line' => ["-  // 3 untested\n  Mutations: 4 tested\n"],
            'a run that stopped before its summary' => [''],
        ];
    }

    #[Test]
    public function canary_fails_when_mutant_runs_stop_on_an_unknown_option(): void
    {
        $recorded = \file_get_contents(\dirname(__DIR__, 2) . '/Fixtures/MutationCanary/leaked-processes-option.txt');
        self::assertIsString($recorded);

        $this->assertRefused($recorded);
    }

    private function assertRefused(string $output): void
    {
        $check = $this->check($output);

        self::assertSame(1, $check->getExitCode(), $check->getOutput());
        self::assertStringContainsString('no untested mutant reported', $check->getErrorOutput());
    }

    private function check(string $output): Process
    {
        $process = new Process([\dirname(__DIR__, 3) . '/bin/mutation-canary-check'], input: $output);
        $process->run();

        return $process;
    }
}

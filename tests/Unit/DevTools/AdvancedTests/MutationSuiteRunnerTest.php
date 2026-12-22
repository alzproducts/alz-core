<?php

declare(strict_types=1);

namespace Tests\Unit\DevTools\AdvancedTests;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Advanced\Runner\MutationSuiteRunner;
use Tests\Advanced\Runner\SuiteFailure;
use Tests\Advanced\Runner\SuiteStatus;

#[CoversNothing]
final class MutationSuiteRunnerTest extends TestCase
{
    #[Test]
    public function a_score_below_the_minimum_fails_with_the_survivors_of_the_run_itself_not_the_canarys(): void
    {
        $outcome = MutationSuiteRunner::outcome('domain-mutation', 2, self::recordedOutput());

        self::assertSame(SuiteStatus::Failed, $outcome->status);
        self::assertSame(
            [
                'mutants' => 230,
                'score' => 58.7,
                'survivors' => [
                    'app/Domain/Shared/Money/ValueObjects/Money.php Line 13: DecrementInteger (uncovered)',
                    'app/Domain/Shared/Money/Validators/VatRoundTripResult.php Line 40: IncrementInteger (untested)',
                ],
            ],
            $outcome->figures,
        );
        self::assertSame(
            ['Mutation score below expected: 58.7 %. Minimum: 90.0 %.'],
            \array_map(static fn(SuiteFailure $failure): string => $failure->message, $outcome->failures),
        );
    }

    #[Test]
    public function a_run_that_exits_zero_with_a_score_passes(): void
    {
        $outcome = MutationSuiteRunner::outcome('domain-mutation', 0, "mutation canary ok: 3 untested\n  Mutations: 1 untested, 9 tested\n  Score:     90.00%\n");

        self::assertSame(SuiteStatus::Passed, $outcome->status);
        self::assertSame(['mutants' => 10, 'score' => 90.0, 'survivors' => []], $outcome->figures);
    }

    #[Test]
    public function a_run_with_no_score_of_its_own_is_errored(): void
    {
        $canaryOnly = "  Mutations: 3 untested, 1 tested\n  Score:     25.00%\nmutation canary ok: 3 untested\n";

        self::assertSame(SuiteStatus::Errored, MutationSuiteRunner::outcome('domain-mutation', 0, $canaryOnly)->status);
        self::assertSame(SuiteStatus::Errored, MutationSuiteRunner::outcome('domain-mutation', 2, '')->status);
    }

    #[Test]
    public function a_run_cut_by_the_time_cap_is_not_finished_whatever_it_printed(): void
    {
        self::assertSame(SuiteStatus::NotFinished, MutationSuiteRunner::outcome('domain-mutation', null, self::recordedOutput())->status);
    }

    private static function recordedOutput(): string
    {
        return (string) \file_get_contents(\dirname(__DIR__, 3) . '/Fixtures/AdvancedTests/mutation-below-minimum.txt');
    }
}

<?php

declare(strict_types=1);

namespace Tests\Unit\DevTools\PHPStan\Rules\Application;

use App\DevTools\PHPStan\Rules\Application\UseCaseExecuteOpensWithInfoLogRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<UseCaseExecuteOpensWithInfoLogRule>
 */
final class UseCaseExecuteOpensWithInfoLogRuleTest extends RuleTestCase
{
    private const string FIXTURES = __DIR__ . '/Fixtures/UseCaseExecuteOpensWithInfoLogRule';

    protected function getRule(): Rule
    {
        return new UseCaseExecuteOpensWithInfoLogRule();
    }

    public function testErrorWhenExecuteDoesNotOpenWithAnInfoLog(): void
    {
        $this->analyse([self::FIXTURES . '/UseCases.php'], [
            [
                'App\Application\RuleFixture\\UseCases\\GuardFirstUseCase::execute() must open with an info log as its first statement.',
                23,
                'Make $this->logger->info(...) the first statement, before guard clauses and early returns.',
            ],
        ]);
    }
}

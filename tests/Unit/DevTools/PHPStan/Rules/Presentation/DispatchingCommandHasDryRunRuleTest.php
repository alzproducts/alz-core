<?php

declare(strict_types=1);

namespace Tests\Unit\DevTools\PHPStan\Rules\Presentation;

use App\DevTools\PHPStan\Rules\Presentation\DispatchingCommandHasDryRunRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<DispatchingCommandHasDryRunRule>
 */
final class DispatchingCommandHasDryRunRuleTest extends RuleTestCase
{
    private const string FIXTURES = __DIR__ . '/Fixtures/DispatchingCommandHasDryRunRule';

    protected function getRule(): Rule
    {
        return new DispatchingCommandHasDryRunRule();
    }

    public function testErrorForADispatchingCommandWithoutDryRun(): void
    {
        $this->analyse([self::FIXTURES . '/Commands.php'], [
            [
                'Console command App\\Presentation\\Console\\Commands\\RuleFixture\\DispatchesWithoutDryRunCommand dispatches jobs but has no --dry-run option.',
                23,
                'Add {--dry-run : List what would be dispatched without dispatching} to the signature and honour it in handle().',
            ],
        ]);
    }
}

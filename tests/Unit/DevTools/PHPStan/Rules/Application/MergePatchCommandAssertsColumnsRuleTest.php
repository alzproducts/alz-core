<?php

declare(strict_types=1);

namespace Tests\Unit\DevTools\PHPStan\Rules\Application;

use App\DevTools\PHPStan\Rules\Application\MergePatchCommandAssertsColumnsRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<MergePatchCommandAssertsColumnsRule>
 */
final class MergePatchCommandAssertsColumnsRuleTest extends RuleTestCase
{
    private const string FIXTURES = __DIR__ . '/Fixtures/MergePatchCommandAssertsColumnsRule';

    protected function getRule(): Rule
    {
        return new MergePatchCommandAssertsColumnsRule();
    }

    public function testErrorForAMergePatchCommandThatSkipsTheAssertion(): void
    {
        $this->analyse([self::FIXTURES . '/Commands.php'], [
            [
                'Merge-patch command App\Application\RuleFixture\\Commands\\UncheckedCommand must call assertMergePatchColumns() in its constructor.',
                27,
                'Use AssertsMergePatchColumnsTrait and call self::assertMergePatchColumns({Field}Enum::cases(), $valuesToSet, $columnsToClear). Canonical: SaveCustomFieldGeneralSettingsCommand.',
            ],
        ]);
    }
}

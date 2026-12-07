<?php

declare(strict_types=1);

namespace Tests\Unit\DevTools\PHPStan\Rules\Infrastructure;

use App\DevTools\PHPStan\Rules\Infrastructure\NoViewModelWriteRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<NoViewModelWriteRule>
 */
final class NoViewModelWriteRuleTest extends RuleTestCase
{
    private const string FIXTURES = __DIR__ . '/Fixtures/NoViewModelWriteRule';

    /**
     * The test container reflects only autoloadable classes, and this fixture reflects sibling classes in its own file.
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        require_once self::FIXTURES . '/Models.php';
    }

    protected function getRule(): Rule
    {
        return new NoViewModelWriteRule();
    }

    public function testErrorForEachWriteOnAViewModel(): void
    {
        $this->analyse([self::FIXTURES . '/Models.php'], [
            [
                'save() called on view model App\\Infrastructure\\RuleFixture\\Models\\ProductViewModel.',
                18,
                'View models are read-only; write through the paired write model.',
            ],
            [
                'update() called on view model App\\Infrastructure\\RuleFixture\\Models\\ProductViewModel.',
                19,
                'View models are read-only; write through the paired write model.',
            ],
            [
                'create() called on view model App\\Infrastructure\\RuleFixture\\Models\\ProductViewModel.',
                20,
                'View models are read-only; write through the paired write model.',
            ],
        ]);
    }
}

<?php

declare(strict_types=1);

namespace Tests\Unit\DevTools\PHPStan\Rules\Exceptions;

use App\DevTools\PHPStan\Rules\Exceptions\ImplementationThrowsSubsetOfInterfaceRule;
use PHPStan\Rules\Exceptions\DefaultExceptionTypeResolver;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<ImplementationThrowsSubsetOfInterfaceRule>
 */
final class ImplementationThrowsSubsetOfInterfaceRuleTest extends RuleTestCase
{
    private const string FIXTURES = __DIR__ . '/Fixtures/ImplementationThrowsSubsetOfInterfaceRule';

    private const string TIP = 'Add it to the interface method\'s @throws so callers typed against the interface handle it.';

    /**
     * The test container reflects only autoloadable classes, and these fixtures reflect sibling classes in their own file.
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        require_once self::FIXTURES . '/Implementations.php';
    }

    protected function getRule(): Rule
    {
        return new ImplementationThrowsSubsetOfInterfaceRule(self::getContainer()->getByType(DefaultExceptionTypeResolver::class));
    }

    public function testErrorForEachThrowTheInterfaceDoesNotDeclare(): void
    {
        $this->analyse([self::FIXTURES . '/Implementations.php'], [
            [
                'Implementation @throws App\RuleFixture\ThrowsSubset\StoreRefused is not declared on App\RuleFixture\ThrowsSubset\OrderStore::save().',
                47,
                self::TIP,
            ],
            [
                'Implementation @throws App\RuleFixture\ThrowsSubset\StoreRefused is not declared on App\RuleFixture\ThrowsSubset\OrderStore::count().',
                55,
                self::TIP,
            ],
        ]);
    }
}

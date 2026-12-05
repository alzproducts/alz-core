<?php

declare(strict_types=1);

namespace Tests\Unit\DevTools\PHPStan\Rules\Exceptions;

use App\DevTools\PHPStan\Rules\Exceptions\DomainExceptionMustExtendBaseRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<DomainExceptionMustExtendBaseRule>
 */
final class DomainExceptionMustExtendBaseRuleTest extends RuleTestCase
{
    private const string FIXTURES = __DIR__ . '/Fixtures/DomainExceptionMustExtendBaseRule';

    protected function getRule(): Rule
    {
        return new DomainExceptionMustExtendBaseRule();
    }

    public function testErrorForABoundedContextExceptionOutsideTheHierarchy(): void
    {
        $this->analyse([self::FIXTURES . '/ContextExceptions.php'], [
            [
                'Domain exception must extend App\Domain\Exceptions\AbstractDomainException (for business rule violations) or LogicException (for programming errors).',
                15,
            ],
        ]);
    }

    public function testNoErrorOutsideAnExceptionsNamespace(): void
    {
        $this->analyse([self::FIXTURES . '/NotAnException.php'], []);
    }
}

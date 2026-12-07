<?php

declare(strict_types=1);

namespace Tests\Unit\DevTools\PHPStan\Rules\Exceptions;

use App\DevTools\PHPStan\Rules\Exceptions\DomainExceptionStaticMessageRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<DomainExceptionStaticMessageRule>
 */
final class DomainExceptionStaticMessageRuleTest extends RuleTestCase
{
    private const string FIXTURES = __DIR__ . '/Fixtures/DomainExceptionStaticMessageRule';

    private const string MESSAGE = 'Domain exception message must be a static string: Sentry groups events by message.';

    private const string TIP = 'Keep the message fixed and carry the dynamic value in a readonly property returned from context().';

    /**
     * The test container reflects only autoloadable classes, and these fixtures reflect sibling classes in their own file.
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        require_once self::FIXTURES . '/Messages.php';
    }

    protected function getRule(): Rule
    {
        return new DomainExceptionStaticMessageRule(self::createReflectionProvider());
    }

    public function testErrorForEachDynamicMessage(): void
    {
        $this->analyse([self::FIXTURES . '/Messages.php'], [
            [self::MESSAGE, 46, self::TIP],
            [self::MESSAGE, 56, self::TIP],
            [self::MESSAGE, 64, self::TIP],
            [self::MESSAGE, 72, self::TIP],
            [self::MESSAGE, 80, self::TIP],
        ]);
    }

    public function testNoErrorOutsideTheDomainLayer(): void
    {
        $this->analyse([self::FIXTURES . '/OutsideDomain.php'], []);
    }
}

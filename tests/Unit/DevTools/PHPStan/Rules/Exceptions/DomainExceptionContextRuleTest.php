<?php

declare(strict_types=1);

namespace Tests\Unit\DevTools\PHPStan\Rules\Exceptions;

use App\DevTools\PHPStan\Rules\Exceptions\DomainExceptionContextRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<DomainExceptionContextRule>
 */
final class DomainExceptionContextRuleTest extends RuleTestCase
{
    private const string FIXTURES = __DIR__ . '/Fixtures/DomainExceptionContextRule';

    protected function getRule(): Rule
    {
        return new DomainExceptionContextRule();
    }

    public function testErrorWhenPropertiesNeverReachContext(): void
    {
        $this->analyse([self::FIXTURES . '/Contexts.php'], [
            [
                'Domain exception App\Domain\RuleFixture\Exceptions\HidesContext declares properties but does not override context().',
                32,
                'Return the properties from context(), merged with parent::context(), so they reach the logs and Sentry.',
            ],
        ]);
    }
}

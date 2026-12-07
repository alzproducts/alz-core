<?php

declare(strict_types=1);

namespace Tests\Unit\DevTools\PHPStan\Rules\Exceptions;

use App\DevTools\PHPStan\Rules\Exceptions\DomainExceptionShapeRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<DomainExceptionShapeRule>
 */
final class DomainExceptionShapeRuleTest extends RuleTestCase
{
    private const string FIXTURES = __DIR__ . '/Fixtures/DomainExceptionShapeRule';

    protected function getRule(): Rule
    {
        return new DomainExceptionShapeRule();
    }

    public function testErrorForAnOpenClassAndEachMutableProperty(): void
    {
        $this->analyse([self::FIXTURES . '/Shapes.php'], [
            ['Concrete Domain exception App\Domain\RuleFixture\Exceptions\NotFinal must be final.', 29],
            ['Domain exception property $attempts must be readonly.', 34],
            ['Domain exception property $orderId must be readonly.', 37],
        ]);
    }
}

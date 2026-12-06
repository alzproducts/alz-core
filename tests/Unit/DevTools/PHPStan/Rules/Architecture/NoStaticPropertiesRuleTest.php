<?php

declare(strict_types=1);

namespace Tests\Unit\DevTools\PHPStan\Rules\Architecture;

use App\DevTools\PHPStan\Rules\Architecture\NoStaticPropertiesRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<NoStaticPropertiesRule>
 */
final class NoStaticPropertiesRuleTest extends RuleTestCase
{
    private const string TAIL = ' are forbidden — Octane persists them across requests. Use constructor injection or request-scoped singletons instead.';

    protected function getRule(): Rule
    {
        return new NoStaticPropertiesRule();
    }

    public function testErrorForStaticPropertyAndStaticVariable(): void
    {
        $this->analyse([__DIR__ . '/Fixtures/NoStaticPropertiesRule/Counter.php'], [
            ['Static properties' . self::TAIL, 9],
            ['Static variables' . self::TAIL, 15],
        ]);
    }
}

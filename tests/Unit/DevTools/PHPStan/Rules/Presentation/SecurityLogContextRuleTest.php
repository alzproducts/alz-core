<?php

declare(strict_types=1);

namespace Tests\Unit\DevTools\PHPStan\Rules\Presentation;

use App\DevTools\PHPStan\Rules\Presentation\SecurityLogContextRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<SecurityLogContextRule>
 */
final class SecurityLogContextRuleTest extends RuleTestCase
{
    private const string FIXTURES = __DIR__ . '/Fixtures/SecurityLogContextRule';

    protected function getRule(): Rule
    {
        return new SecurityLogContextRule();
    }

    public function testErrorWhenSecurityLogContextLacksRequiredKeys(): void
    {
        $this->analyse([self::FIXTURES . '/Loggers.php'], [
            [
                'Security log context lacks path, ip.',
                19,
                'Pass a literal context array with event, path, ip and, where known, user_id and email.',
            ],
            [
                'Security log context lacks event.',
                24,
                'Pass a literal context array with event, path, ip and, where known, user_id and email.',
            ],
        ]);
    }
}

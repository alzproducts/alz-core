<?php

declare(strict_types=1);

namespace Tests\Unit\DevTools\PHPStan\Rules\Presentation;

use App\DevTools\PHPStan\Rules\Presentation\MiddlewareSecretComparisonRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<MiddlewareSecretComparisonRule>
 */
final class MiddlewareSecretComparisonRuleTest extends RuleTestCase
{
    private const string FIXTURES = __DIR__ . '/Fixtures/MiddlewareSecretComparisonRule';

    protected function getRule(): Rule
    {
        return new MiddlewareSecretComparisonRule();
    }

    public function testErrorForEachTimingUnsafeSecretComparison(): void
    {
        $this->analyse([self::FIXTURES . '/Middleware.php'], [
            [
                'Middleware compares a secret with a timing-unsafe comparison.',
                16,
                'Use hash_equals($known, $supplied) for every HMAC, signature and bypass-secret comparison.',
            ],
            [
                'Middleware compares a secret with a timing-unsafe comparison.',
                20,
                'Use hash_equals($known, $supplied) for every HMAC, signature and bypass-secret comparison.',
            ],
        ]);
    }
}

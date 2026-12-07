<?php

declare(strict_types=1);

namespace Tests\Unit\DevTools\PHPStan\Rules\Presentation;

use App\DevTools\PHPStan\Rules\Presentation\MiddlewareReadonlyClassRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<MiddlewareReadonlyClassRule>
 */
final class MiddlewareReadonlyClassRuleTest extends RuleTestCase
{
    private const string FIXTURES = __DIR__ . '/Fixtures/MiddlewareReadonlyClassRule';

    protected function getRule(): Rule
    {
        return new MiddlewareReadonlyClassRule();
    }

    public function testErrorForMiddlewareThatCouldBeReadonly(): void
    {
        $this->analyse([self::FIXTURES . '/Middleware.php'], [
            [
                'Middleware App\\Presentation\\Http\\RuleFixture\\PromotableMiddleware holds only readonly properties; declare it final readonly class.',
                14,
                'Canonical: DetectRefreshMiddleware.',
            ],
            [
                'Middleware App\\Presentation\\Http\\RuleFixture\\StatelessMiddleware holds only readonly properties; declare it final readonly class.',
                19,
                'Canonical: DetectRefreshMiddleware.',
            ],
        ]);
    }
}

<?php

declare(strict_types=1);

namespace Tests\Unit\DevTools\PHPStan\Rules\Presentation;

use App\DevTools\PHPStan\Rules\Presentation\MiddlewareNoRawJsonResponseRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<MiddlewareNoRawJsonResponseRule>
 */
final class MiddlewareNoRawJsonResponseRuleTest extends RuleTestCase
{
    private const string FIXTURES = __DIR__ . '/Fixtures/MiddlewareNoRawJsonResponseRule';

    protected function getRule(): Rule
    {
        return new MiddlewareNoRawJsonResponseRule();
    }

    public function testErrorForEachRawJsonErrorBody(): void
    {
        $this->analyse([self::FIXTURES . '/Middleware.php'], [
            [
                'Middleware rejects with a raw JSON error body.',
                15,
                'Return new ApiErrorResponseDTO(...)->toJsonResponse() to keep the shared error envelope.',
            ],
            [
                'Middleware rejects with a raw JSON error body.',
                19,
                'Return new ApiErrorResponseDTO(...)->toJsonResponse() to keep the shared error envelope.',
            ],
        ]);
    }
}

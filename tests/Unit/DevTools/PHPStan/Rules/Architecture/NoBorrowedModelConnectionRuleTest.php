<?php

declare(strict_types=1);

namespace Tests\Unit\DevTools\PHPStan\Rules\Architecture;

use App\DevTools\PHPStan\Rules\Architecture\NoBorrowedModelConnectionRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<NoBorrowedModelConnectionRule>
 */
final class NoBorrowedModelConnectionRuleTest extends RuleTestCase
{
    private const string MESSAGE = 'Use DatabaseGateway::connection() for raw SQL — '
        . 'do not borrow the connection from an Eloquent model or builder.';

    protected function getRule(): Rule
    {
        return new NoBorrowedModelConnectionRule();
    }

    public function testFlagsEloquentReceiversOnly(): void
    {
        $this->analyse([__DIR__ . '/Fixtures/NoBorrowedModelConnectionRule/Connections.php'], [
            [self::MESSAGE, 16],
            [self::MESSAGE, 17],
            [self::MESSAGE, 18],
        ]);
    }
}

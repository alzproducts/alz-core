<?php

declare(strict_types=1);

namespace Tests\Unit\DevTools\PHPStan\Rules\Architecture;

use App\DevTools\PHPStan\Rules\Architecture\PayloadOmitsNullRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<PayloadOmitsNullRule>
 */
final class PayloadOmitsNullRuleTest extends RuleTestCase
{
    private const string MESSAGE = 'toArray() returns a field that may be null; omit it instead.';

    private const string TIP = 'Wrap the array: \array_filter([...], static fn(mixed $value): bool => $value !== null).';

    protected function getRule(): Rule
    {
        return new PayloadOmitsNullRule();
    }

    public function testFlagsNullableFieldsInHelpScoutAndLinnworksPayloadsOnly(): void
    {
        $this->analyse([__DIR__ . '/Fixtures/PayloadOmitsNullRule/Payloads.php'], [
            [self::MESSAGE, 13, self::TIP],
            [self::MESSAGE, 38, self::TIP],
            [self::MESSAGE, 44, self::TIP],
        ]);
    }
}

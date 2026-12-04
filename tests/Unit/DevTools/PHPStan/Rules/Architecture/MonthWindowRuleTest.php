<?php

declare(strict_types=1);

namespace Tests\Unit\DevTools\PHPStan\Rules\Architecture;

use App\DevTools\PHPStan\Rules\Architecture\MonthWindowRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<MonthWindowRule>
 */
final class MonthWindowRuleTest extends RuleTestCase
{
    private const string TIP = 'Chain it straight after startOfMonth(): ->startOfMonth()->subMonths($n).';

    protected function getRule(): Rule
    {
        return new MonthWindowRule();
    }

    public function testErrorForMonthSubtractionNotAnchoredToStartOfMonth(): void
    {
        $this->analyse([__DIR__ . '/Fixtures/MonthWindowRule/Windows.php'], [
            ['subMonths() on a date not anchored to the start of its month.', 15, self::TIP],
            ['subMonth() on a date not anchored to the start of its month.', 16, self::TIP],
            ['subMonthsNoOverflow() on a date not anchored to the start of its month.', 17, self::TIP],
            ['modify() on a date not anchored to the start of its month.', 19, self::TIP],
        ]);
    }
}

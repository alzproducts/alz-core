<?php

declare(strict_types=1);

namespace Tests\Unit\DevTools\PHPStan\Rules\Architecture;

use App\DevTools\PHPStan\Rules\Architecture\NoDecimalMoneyIdentityComparisonRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<NoDecimalMoneyIdentityComparisonRule>
 */
final class NoDecimalMoneyIdentityComparisonRuleTest extends RuleTestCase
{
    private const string TIP = 'Use $a->compare($b) === 0 (ADR-0022).';

    protected function getRule(): Rule
    {
        return new NoDecimalMoneyIdentityComparisonRule();
    }

    public function testErrorForIdentityOperatorsOnDecimalMoney(): void
    {
        $this->analyse([__DIR__ . '/Fixtures/NoDecimalMoneyIdentityComparisonRule/Comparisons.php'], [
            ['DecimalMoney compared with ===.', 14, self::TIP],
            ['DecimalMoney compared with !==.', 15, self::TIP],
        ]);
    }
}

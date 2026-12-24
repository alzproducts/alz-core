<?php

declare(strict_types=1);

namespace Tests\Unit\DevTools\PHPStan\Rules\Architecture;

use App\DevTools\PHPStan\Rules\Architecture\QuickBooksNoFloatTaxRateRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<QuickBooksNoFloatTaxRateRule>
 */
final class QuickBooksNoFloatTaxRateRuleTest extends RuleTestCase
{
    private const string MESSAGE = 'QuickBooks code reads the float value of a TaxRate.';

    private const string TIP = 'Convert it with SupportedVatRate::fromTaxRate() and use vatOn() or multiplier().';

    protected function getRule(): Rule
    {
        return new QuickBooksNoFloatTaxRateRule();
    }

    public function testFlagsFloatReadsInQuickBooksCodeOnly(): void
    {
        $this->analyse([__DIR__ . '/Fixtures/QuickBooksNoFloatTaxRateRule/Rates.php'], [
            [self::MESSAGE, 13, self::TIP],
            [self::MESSAGE, 18, self::TIP],
        ]);
    }
}

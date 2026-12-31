<?php

declare(strict_types=1);

namespace Tests\Unit\DevTools\PHPStan\Rules\Architecture;

use App\DevTools\PHPStan\Rules\Architecture\BritishDateFormatLiteralRule;
use App\Domain\Shared\ValueObjects\DateFormat;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use ReflectionClass;

/**
 * @extends RuleTestCase<BritishDateFormatLiteralRule>
 */
final class BritishDateFormatLiteralRuleTest extends RuleTestCase
{
    protected function getRule(): Rule
    {
        return new BritishDateFormatLiteralRule();
    }

    public function testFlagsALiteralOutsideDateFormat(): void
    {
        $this->analyse([__DIR__ . '/Fixtures/BritishDateFormatLiteralRule/Dates.php'], [
            ['British date format written as a literal.', 12, 'Use a DateFormat constant.'],
            ['British date format written as a literal.', 21, 'Use a DateFormat constant.'],
        ]);
    }

    public function testAllowsTheLiteralsInDateFormat(): void
    {
        $this->analyse([(string) new ReflectionClass(DateFormat::class)->getFileName()], []);
    }
}

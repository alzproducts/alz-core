<?php

declare(strict_types=1);

namespace Tests\Unit\DevTools\PHPStan\Rules\Architecture;

use App\DevTools\PHPStan\Rules\Architecture\NoEchoRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<NoEchoRule>
 */
final class NoEchoRuleTest extends RuleTestCase
{
    private const string TIP = 'In a console command use $this->info(), ->warn(), ->line() or ->table(); elsewhere log or return the value.';

    protected function getRule(): Rule
    {
        return new NoEchoRule();
    }

    public function testErrorForEchoAndPrint(): void
    {
        $this->analyse([__DIR__ . '/Fixtures/NoEchoRule/Printer.php'], [
            ['Raw echo writes straight to stdout.', 11, self::TIP],
            ['Raw print writes straight to stdout.', 12, self::TIP],
        ]);
    }
}

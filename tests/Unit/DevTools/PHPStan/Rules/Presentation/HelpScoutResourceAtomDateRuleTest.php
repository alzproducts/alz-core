<?php

declare(strict_types=1);

namespace Tests\Unit\DevTools\PHPStan\Rules\Presentation;

use App\DevTools\PHPStan\Rules\Presentation\HelpScoutResourceAtomDateRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<HelpScoutResourceAtomDateRule>
 */
final class HelpScoutResourceAtomDateRuleTest extends RuleTestCase
{
    protected function getRule(): Rule
    {
        return new HelpScoutResourceAtomDateRule();
    }

    public function testFlagsNonAtomDateFormatsOnly(): void
    {
        $this->analyse([__DIR__ . '/Fixtures/HelpScoutResources/DatedResource.php'], [
            ['Format HelpScout resource dates with DateTimeInterface::ATOM.', 26],
            ['Format HelpScout resource dates with DateTimeInterface::ATOM.', 27],
            ['Format HelpScout resource dates with DateTimeInterface::ATOM.', 28],
        ]);
    }
}

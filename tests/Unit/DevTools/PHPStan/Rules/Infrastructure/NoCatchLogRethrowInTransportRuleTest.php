<?php

declare(strict_types=1);

namespace Tests\Unit\DevTools\PHPStan\Rules\Infrastructure;

use App\DevTools\PHPStan\Rules\Infrastructure\NoCatchLogRethrowInTransportRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<NoCatchLogRethrowInTransportRule>
 */
final class NoCatchLogRethrowInTransportRuleTest extends RuleTestCase
{
    private const string FIXTURES = __DIR__ . '/Fixtures/NoCatchLogRethrowInTransportRule';

    protected function getRule(): Rule
    {
        return new NoCatchLogRethrowInTransportRule();
    }

    public function testErrorForACatchThatOnlyLogsAndRethrows(): void
    {
        $this->analyse([self::FIXTURES . '/Transports.php'], [
            [
                'Transport catch block only logs and rethrows the caught exception.',
                19,
                'Translate it to the Domain API exception for the condition (see LinnworksHttpTransport), or let it propagate.',
            ],
        ]);
    }
}

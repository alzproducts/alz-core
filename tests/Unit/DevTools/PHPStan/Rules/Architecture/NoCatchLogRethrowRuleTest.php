<?php

declare(strict_types=1);

namespace Tests\Unit\DevTools\PHPStan\Rules\Architecture;

use App\DevTools\PHPStan\Rules\Architecture\NoCatchLogRethrowRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<NoCatchLogRethrowRule>
 */
final class NoCatchLogRethrowRuleTest extends RuleTestCase
{
    private const string FIXTURES = __DIR__ . '/Fixtures/NoCatchLogRethrowRule';

    private const string MESSAGE = 'Catch block only logs and rethrows the caught exception.';

    private const string TRANSPORT_TIP = 'Translate it to the Domain API exception for the condition (see LinnworksHttpTransport), or let it propagate.';

    private const string APPLICATION_TIP = 'Let it propagate: Infrastructure has logged the technical detail and Presentation decides the response.';

    protected function getRule(): Rule
    {
        return new NoCatchLogRethrowRule();
    }

    public function testFlagsATransportCatchThatOnlyLogsAndRethrows(): void
    {
        $this->analyse([self::FIXTURES . '/Transports.php'], [
            [self::MESSAGE, 19, self::TRANSPORT_TIP],
            [self::MESSAGE, 50, self::TRANSPORT_TIP],
        ]);
    }

    public function testFlagsAnApplicationCatchThatOnlyLogsAndRethrows(): void
    {
        $this->analyse([self::FIXTURES . '/UseCases.php'], [
            [self::MESSAGE, 19, self::APPLICATION_TIP],
        ]);
    }
}

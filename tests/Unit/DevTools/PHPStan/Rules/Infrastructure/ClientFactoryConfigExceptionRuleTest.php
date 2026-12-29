<?php

declare(strict_types=1);

namespace Tests\Unit\DevTools\PHPStan\Rules\Infrastructure;

use App\DevTools\PHPStan\Rules\Infrastructure\ClientFactoryConfigExceptionRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<ClientFactoryConfigExceptionRule>
 */
final class ClientFactoryConfigExceptionRuleTest extends RuleTestCase
{
    private const string MESSAGE = 'A client factory reports a bad config value with something other than a domain exception.';

    private const string TIP = 'Throw InvalidConfigurationException($envVar) for a value that is missing, empty or wrong-typed: it groups config gaps for monitoring. Canonical: LinnworksClientFactory.';

    protected function getRule(): Rule
    {
        return new ClientFactoryConfigExceptionRule();
    }

    public function testFlagsGenericExceptionsAndAssertions(): void
    {
        $this->analyse([__DIR__ . '/Fixtures/ClientFactoryConfigExceptionRule/Factories.php'], [
            [self::MESSAGE, 15, self::TIP],
            [self::MESSAGE, 20, self::TIP],
        ]);
    }
}

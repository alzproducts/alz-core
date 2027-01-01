<?php

declare(strict_types=1);

namespace Tests\Unit\DevTools\PHPStan\Rules\Architecture;

use App\DevTools\PHPStan\Rules\Architecture\ProviderConfigExceptionRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<ProviderConfigExceptionRule>
 */
final class ProviderConfigExceptionRuleTest extends RuleTestCase
{
    private const string FIXTURES = __DIR__ . '/Fixtures/ProviderConfigExceptionRule';

    private const string MESSAGE = 'A provider method that reads config throws something other than InvalidConfigurationException.';

    private const string TIP = 'Throw InvalidConfigurationException($configKey, $message) for a missing or invalid value: its config_key groups config gaps for monitoring. Move any other check to its own method.';

    protected function getRule(): Rule
    {
        return new ProviderConfigExceptionRule();
    }

    public function testFlagsAnotherExceptionInAProviderMethodThatReadsConfig(): void
    {
        $this->analyse([self::FIXTURES . '/Providers.php', self::FIXTURES . '/OutsideProviders.php'], [
            [self::MESSAGE, 19, self::TIP],
            [self::MESSAGE, 27, self::TIP],
        ]);
    }
}

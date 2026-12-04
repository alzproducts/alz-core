<?php

declare(strict_types=1);

namespace Tests\Unit\DevTools\PHPStan\Rules\Architecture;

use App\DevTools\PHPStan\Rules\Architecture\DomainPurityRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<DomainPurityRule>
 */
final class DomainPurityRuleTest extends RuleTestCase
{
    private const string FIXTURES = __DIR__ . '/Fixtures/DomainPurityRule';

    private const string TIP = 'Pass the value in as a constructor or method argument from Application or Infrastructure.';

    protected function getRule(): Rule
    {
        return new DomainPurityRule('App\\DevTools\\PHPStan\\Rules\\Architecture\\Fixtures\\DomainPurityRule\\Domain\\');
    }

    public function testErrorForEachExternalStateRead(): void
    {
        $this->analyse([self::FIXTURES . '/Domain/Impure.php'], [
            ['Domain code reads the clock.', 16, self::TIP],
            ['Domain code reads the clock.', 17, self::TIP],
            ['Domain code reads the clock.', 18, self::TIP],
            ['Domain code reads the clock.', 19, self::TIP],
            ['Domain code reads the clock.', 20, self::TIP],
            ['Domain code reads randomness.', 21, self::TIP],
            ['Domain code reads randomness.', 22, self::TIP],
            ['Domain code reads the environment.', 23, self::TIP],
            ['Domain code reads the filesystem.', 24, self::TIP],
            ['Domain code reads the network.', 25, self::TIP],
            ['Domain code reads the clock.', 26, self::TIP],
            ['Domain code reads the environment.', 27, self::TIP],
            ['Domain code reads the environment.', 28, self::TIP],
        ]);
    }

    public function testNoErrorForFixedDatesAndPureFunctions(): void
    {
        $this->analyse([self::FIXTURES . '/Domain/Pure.php'], []);
    }

    public function testNoErrorOutsideTheDomainNamespace(): void
    {
        $this->analyse([self::FIXTURES . '/Infrastructure/Clocked.php'], []);
    }
}

<?php

declare(strict_types=1);

namespace Tests\Unit\DevTools\PHPStan\Rules\Infrastructure;

use App\DevTools\PHPStan\Rules\Infrastructure\NoModelConnectionPropertyRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<NoModelConnectionPropertyRule>
 */
final class NoModelConnectionPropertyRuleTest extends RuleTestCase
{
    protected function getRule(): Rule
    {
        return new NoModelConnectionPropertyRule();
    }

    public function testIgnoresConnectionOnNonModel(): void
    {
        $this->analyse([__DIR__ . '/Fixtures/ModelConnection/ConnectionHolder.php'], []);
    }

    public function testFlagsConnectionOnModel(): void
    {
        $this->analyse([__DIR__ . '/Fixtures/ModelConnection/ConnectionPinnedModel.php'], [
            [
                'Do not set $connection on an Eloquent model: models use the default pgsql, '
                . 'alz-core\'s only connection.',
                12,
            ],
        ]);
    }
}

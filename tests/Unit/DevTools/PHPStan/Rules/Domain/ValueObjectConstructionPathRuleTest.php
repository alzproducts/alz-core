<?php

declare(strict_types=1);

namespace Tests\Unit\DevTools\PHPStan\Rules\Domain;

use App\DevTools\PHPStan\Rules\Domain\ValueObjectConstructionPathRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<ValueObjectConstructionPathRule>
 */
final class ValueObjectConstructionPathRuleTest extends RuleTestCase
{
    private const string FIXTURES = __DIR__ . '/Fixtures/ValueObjectConstructionPathRule';

    protected function getRule(): Rule
    {
        return new ValueObjectConstructionPathRule();
    }

    public function testErrorForEachWireFormatAndTrustedConstructionPath(): void
    {
        $this->analyse([self::FIXTURES . '/ValueObjects.php'], [
            [
                'App\\Domain\\RuleFixture\\ValueObjects\\Price implements JsonSerializable commits a Domain value object to a wire format.',
                19,
                'Presentation resources own wire format; map the value object there.',
            ],
            [
                'App\\Domain\\RuleFixture\\ValueObjects\\Price::jsonSerialize() commits a Domain value object to a wire format.',
                23,
                'Presentation resources own wire format; map the value object there.',
            ],
            [
                'App\\Domain\\RuleFixture\\ValueObjects\\Price::toJson() commits a Domain value object to a wire format.',
                28,
                'Presentation resources own wire format; map the value object there.',
            ],
            [
                'App\\Domain\\RuleFixture\\ValueObjects\\Code::fromTrusted() adds a trusted construction path that skips validation.',
                38,
                'Validate in the constructor or a validating factory; only Sku::fromTrusted() and Gtin::fromTrusted() skip validation.',
            ],
            [
                'App\\Domain\\RuleFixture\\ValueObjects\\Code::unchecked() adds a trusted construction path that skips validation.',
                43,
                'Validate in the constructor or a validating factory; only Sku::fromTrusted() and Gtin::fromTrusted() skip validation.',
            ],
        ]);
    }
}

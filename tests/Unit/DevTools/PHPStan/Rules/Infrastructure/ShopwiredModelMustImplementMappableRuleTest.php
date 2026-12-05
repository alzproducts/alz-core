<?php

declare(strict_types=1);

namespace Tests\Unit\DevTools\PHPStan\Rules\Infrastructure;

use App\DevTools\PHPStan\Rules\Infrastructure\ShopwiredModelMustImplementMappableRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<ShopwiredModelMustImplementMappableRule>
 */
final class ShopwiredModelMustImplementMappableRuleTest extends RuleTestCase
{
    protected function getRule(): Rule
    {
        return new ShopwiredModelMustImplementMappableRule(self::createReflectionProvider());
    }

    public function testModelWithSiblingMapperPasses(): void
    {
        $this->analyse([__DIR__ . '/Fixtures/Infrastructure/Catalog/Models/MappedModel.php'], []);
    }

    public function testModelWithoutConversionOrMapperFails(): void
    {
        $this->analyse([__DIR__ . '/Fixtures/Infrastructure/Catalog/Models/UnmappedModel.php'], [
            [
                'Shopwired/Catalog model must implement DomainConvertibleInterface '
                . '(toDomain) or EloquentDomainMappableInterface (bidirectional), '
                . 'or have a sibling Mappers\\{Model}Mapper class, to expose Domain conversion.',
                9,
            ],
        ]);
    }
}

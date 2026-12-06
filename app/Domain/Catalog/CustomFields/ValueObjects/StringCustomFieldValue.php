<?php

declare(strict_types=1);

namespace App\Domain\Catalog\CustomFields\ValueObjects;

use Webmozart\Assert\Assert;

final readonly class StringCustomFieldValue extends AbstractCustomFieldValue
{
    public function __construct(
        ConfiguredFieldDefinition $definition,
        public string $value,
    ) {
        // intentional: allowedValues is checked by CustomFieldValueFactory::fromRawFields, not here, so a stale stored choice still constructs
        Assert::true(
            $definition->base->type->isStringType(),
            "StringCustomFieldValue requires string type (Text/Choice/List), got '{$definition->base->type->value}'",
        );

        parent::__construct($definition);
    }

    public function rawValue(): string
    {
        return $this->value;
    }
}

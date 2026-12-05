<?php

declare(strict_types=1);

namespace App\Domain\Catalog\CustomFields\Exceptions;

use App\Domain\Catalog\CustomFields\Enums\CustomFieldType;
use App\Domain\Catalog\CustomFields\ValueObjects\ConfiguredFieldDefinition;
use App\Domain\Exceptions\AbstractDomainException;
use Override;
use Throwable;

final class InvalidCustomFieldValueException extends AbstractDomainException
{
    public readonly string $rawValueType;

    public function __construct(
        public readonly string $fieldName,
        public readonly CustomFieldType $expectedType,
        public readonly string $actualType,
        public readonly mixed $rawValue,
        ?Throwable $previous = null,
    ) {
        $this->rawValueType = \get_debug_type($rawValue);
        parent::__construct('Custom field value type mismatch', previous: $previous);
    }

    public static function forMismatch(ConfiguredFieldDefinition $definition, mixed $value): self
    {
        return new self(
            fieldName: $definition->base->name,
            expectedType: $definition->base->type,
            actualType: \get_debug_type($value),
            rawValue: $value,
        );
    }

    #[Override]
    public function context(): array
    {
        return [
            'field_name' => $this->fieldName,
            'expected_type' => $this->expectedType->value,
            'actual_type' => $this->actualType,
            'raw_value_type' => $this->rawValueType,
        ];
    }
}

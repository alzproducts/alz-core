<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Factories;

use App\Application\Contracts\Catalog\CustomFieldRepositoryInterface;
use App\Application\Contracts\Shopwired\CustomFieldValueFactoryInterface;
use App\Domain\Catalog\CustomFields\Enums\CustomFieldItemType;
use App\Domain\Catalog\CustomFields\Enums\CustomFieldType;
use App\Domain\Catalog\CustomFields\Exceptions\CustomFieldNotFoundException;
use App\Domain\Catalog\CustomFields\Exceptions\InvalidCustomFieldValueException;
use App\Domain\Catalog\CustomFields\ValueObjects\AbstractCustomFieldValue;
use App\Domain\Catalog\CustomFields\ValueObjects\ConfiguredFieldDefinition;
use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldValueList;
use App\Domain\Catalog\CustomFields\ValueObjects\DateTimeCustomFieldValue;
use App\Domain\Catalog\CustomFields\ValueObjects\ProductListCustomFieldValue;
use App\Domain\Catalog\CustomFields\ValueObjects\StringCustomFieldValue;
use App\Domain\Catalog\CustomFields\ValueObjects\ToggleCustomFieldValue;
use App\Domain\Catalog\CustomFields\ValueObjects\ValueListCustomFieldValue;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Infrastructure\Shopwired\CustomFields\ClearedCustomField;
use App\Infrastructure\Shopwired\CustomFields\CustomFieldDefinitionRegistry;

final class CustomFieldValueFactory implements CustomFieldValueFactoryInterface
{
    private ?CustomFieldDefinitionRegistry $registry = null;

    public function __construct(
        private readonly CustomFieldRepositoryInterface $customFieldRepository,
        private readonly CustomFieldItemType $itemType,
    ) {}

    /**
     * @param array<string, mixed> $rawFields
     *
     * @throws CustomFieldNotFoundException
     * @throws InvalidCustomFieldValueException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function fromRawFields(array $rawFields): CustomFieldValueList
    {
        $result = [];

        foreach ($rawFields as $name => $value) {
            $definition = $this->registry()->findByName($name);

            if ($definition === null) {
                throw new CustomFieldNotFoundException(
                    fieldName: $name,
                    itemType: $this->itemType,
                );
            }

            if (ClearedCustomField::isRequestedBy($value)) {
                continue;
            }

            if ($definition->base->hasAllowedValues() && \is_string($value) && !$definition->base->isValueAllowed($value)) {
                throw new InvalidCustomFieldValueException(
                    fieldName: $name,
                    expectedType: $definition->base->type,
                    actualType: 'string (invalid choice)',
                    rawValue: $value,
                );
            }

            $result[] = self::createTypedValueFromDefinition($definition, $value);
        }

        return CustomFieldValueList::from($result);
    }

    /**
     * @throws InvalidCustomFieldValueException
     */
    public static function createTypedValueFromDefinition(ConfiguredFieldDefinition $definition, mixed $value): AbstractCustomFieldValue
    {
        return match ($definition->base->type) {
            CustomFieldType::Text,
            CustomFieldType::Choice,
            CustomFieldType::List => self::createStringValue($definition, $value),

            CustomFieldType::Toggle => self::createToggleValue($definition, $value),

            CustomFieldType::Date,
            CustomFieldType::DateTime => self::createDateTimeValue($definition, $value),

            CustomFieldType::ValueList => self::createValueListValue($definition, $value),

            CustomFieldType::ProductList => self::createProductListValue($definition, $value),
        };
    }

    /**
     * @throws InvalidCustomFieldValueException
     */
    private static function createStringValue(ConfiguredFieldDefinition $definition, mixed $value): StringCustomFieldValue
    {
        if (!\is_string($value)) {
            throw InvalidCustomFieldValueException::forMismatch($definition, $value);
        }

        return new StringCustomFieldValue($definition, $value);
    }

    /**
     * @throws InvalidCustomFieldValueException
     */
    private static function createToggleValue(ConfiguredFieldDefinition $definition, mixed $value): ToggleCustomFieldValue
    {
        if (!\is_bool($value)) {
            throw InvalidCustomFieldValueException::forMismatch($definition, $value);
        }

        return new ToggleCustomFieldValue($definition, $value);
    }

    /**
     * @throws InvalidCustomFieldValueException
     */
    private static function createDateTimeValue(ConfiguredFieldDefinition $definition, mixed $value): DateTimeCustomFieldValue
    {
        if (\is_string($value)) {
            return DateTimeCustomFieldValue::fromDateString($definition, $value);
        }

        if (\is_int($value)) {
            return DateTimeCustomFieldValue::fromTimestamp($definition, $value);
        }

        throw InvalidCustomFieldValueException::forMismatch($definition, $value);
    }

    /**
     * @throws InvalidCustomFieldValueException
     */
    private static function createValueListValue(ConfiguredFieldDefinition $definition, mixed $value): ValueListCustomFieldValue
    {
        if (!\is_array($value)) {
            throw InvalidCustomFieldValueException::forMismatch($definition, $value);
        }

        foreach ($value as $item) {
            if (!\is_string($item)) {
                throw new InvalidCustomFieldValueException(
                    fieldName: $definition->base->name,
                    expectedType: $definition->base->type,
                    actualType: 'array with non-string element: ' . \get_debug_type($item),
                    rawValue: $value,
                );
            }
        }

        /** @var list<string> $value */
        return new ValueListCustomFieldValue($definition, $value);
    }

    /**
     * @throws InvalidCustomFieldValueException
     */
    private static function createProductListValue(ConfiguredFieldDefinition $definition, mixed $value): ProductListCustomFieldValue
    {
        if (!\is_array($value)) {
            throw InvalidCustomFieldValueException::forMismatch($definition, $value);
        }

        $productIds = [];

        foreach ($value as $item) {
            $productIds[] = self::toProductId($definition, $item, $value);
        }

        return new ProductListCustomFieldValue($definition, $productIds);
    }

    /**
     * @param array<mixed> $rawValue
     *
     * @throws InvalidCustomFieldValueException
     */
    private static function toProductId(ConfiguredFieldDefinition $definition, mixed $item, array $rawValue): int
    {
        if (!\is_int($item) || $item <= 0) {
            throw new InvalidCustomFieldValueException(
                fieldName: $definition->base->name,
                expectedType: $definition->base->type,
                actualType: 'array with invalid product ID: ' . \get_debug_type($item),
                rawValue: $rawValue,
            );
        }

        return $item;
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function registry(): CustomFieldDefinitionRegistry
    {
        if ($this->registry === null) {
            $definitions = $this->customFieldRepository->findAll();
            $this->registry = CustomFieldDefinitionRegistry::forItemType($definitions, $this->itemType);
        }

        return $this->registry;
    }
}

<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Factories;

use App\Application\Contracts\Catalog\CustomFieldRepositoryInterface;
use App\Domain\Catalog\CustomFields\Enums\CustomFieldItemType;
use App\Domain\Catalog\CustomFields\Exceptions\InvalidCustomFieldValueException;
use App\Domain\Catalog\CustomFields\ValueObjects\AbstractCustomFieldValue;
use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldValueList;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Data\MissingRequiredDataException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Infrastructure\Shopwired\CustomFields\ClearedCustomField;
use App\Infrastructure\Shopwired\CustomFields\CustomFieldDefinitionRegistry;
use App\Infrastructure\Shopwired\CustomFields\UnknownCustomFieldReporter;

final class CustomFieldFactory
{
    private ?CustomFieldDefinitionRegistry $registry = null;

    public function __construct(
        private readonly CustomFieldRepositoryInterface $customFieldRepository,
        private readonly CustomFieldItemType $itemType,
        private readonly UnknownCustomFieldReporter $reporter,
    ) {}

    /**
     * @param array<string, mixed> $rawFields
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidCustomFieldValueException
     * @throws MissingRequiredDataException
     */
    public function fromRawFields(array $rawFields): CustomFieldValueList
    {
        $result = [];

        foreach ($rawFields as $name => $value) {
            $typed = $this->resolveTypedValue($name, $value);

            if ($typed !== null) {
                $result[] = $typed;
            }
        }

        return CustomFieldValueList::from($result);
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidCustomFieldValueException
     * @throws MissingRequiredDataException
     */
    private function resolveTypedValue(string $name, mixed $value): ?AbstractCustomFieldValue
    {
        $definition = $this->registry()->findByName($name);

        if ($definition === null) {
            $this->reporter->record($this->itemType, $name);

            return null;
        }

        if (ClearedCustomField::isRequestedBy($value)) {
            return null;
        }

        return CustomFieldValueFactory::createTypedValueFromDefinition($definition, $value);
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     * @throws MissingRequiredDataException
     */
    private function registry(): CustomFieldDefinitionRegistry
    {
        if ($this->registry === null) {
            $definitions = $this->customFieldRepository->findAll();

            if ($definitions === []) {
                throw new MissingRequiredDataException(
                    dataType: 'custom field definitions',
                    operation: "CustomFieldFactory ({$this->itemType->value})",
                    resolution: 'Run php artisan dev:seed-fake',
                );
            }

            $this->registry = CustomFieldDefinitionRegistry::forItemType($definitions, $this->itemType);
        }

        return $this->registry;
    }
}

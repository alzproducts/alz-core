<?php

declare(strict_types=1);

namespace App\Application\Catalog\Validators;

use App\Application\Contracts\Shopwired\CustomFieldValueFactoryInterface;
use App\Domain\Catalog\CustomFields\Exceptions\CustomFieldNotFoundException;
use App\Domain\Catalog\CustomFields\Exceptions\InvalidCustomFieldValueException;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\Shared\Validation\Contracts\ValidatorInterface;

final readonly class CustomFieldSubmissionValidator implements ValidatorInterface
{
    /**
     * @param array<string, string|int|bool|list<string>|list<int>|null> $rawFields
     */
    public function __construct(
        private CustomFieldValueFactoryInterface $factory,
        private array $rawFields,
    ) {}

    /**
     * @throws DatabaseExceptionInterface
     */
    public function validate(): CustomFieldSubmissionResult
    {
        try {
            $values = $this->factory->fromRawFields($this->rawFields);

            return CustomFieldSubmissionResult::valid(\array_replace($this->rawFields, $values->shopwiredTimestamps()));
        } catch (CustomFieldNotFoundException $e) {
            return CustomFieldSubmissionResult::unknownField($e->fieldName, $e->itemType);
        } catch (InvalidCustomFieldValueException $e) {
            return CustomFieldSubmissionResult::invalidValue($e->fieldName, $e->expectedType, $e->actualType);
        }
    }
}

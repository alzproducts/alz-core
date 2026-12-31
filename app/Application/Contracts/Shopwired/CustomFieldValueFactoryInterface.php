<?php

declare(strict_types=1);

namespace App\Application\Contracts\Shopwired;

use App\Domain\Catalog\CustomFields\Exceptions\CustomFieldNotFoundException;
use App\Domain\Catalog\CustomFields\Exceptions\InvalidCustomFieldValueException;
use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldValueList;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;

interface CustomFieldValueFactoryInterface
{
    /**
     * @param array<string, mixed> $rawFields
     *
     * @throws CustomFieldNotFoundException
     * @throws InvalidCustomFieldValueException
     * @throws DatabaseExceptionInterface
     */
    public function fromRawFields(array $rawFields): CustomFieldValueList;
}

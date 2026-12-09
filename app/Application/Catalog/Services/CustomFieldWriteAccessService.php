<?php

declare(strict_types=1);

namespace App\Application\Catalog\Services;

use App\Application\Contracts\Catalog\CustomFieldRepositoryInterface;
use App\Domain\Catalog\CustomFields\Enums\CustomFieldItemType;
use App\Domain\Catalog\CustomFields\Enums\FieldAccess;
use App\Domain\Catalog\CustomFields\Exceptions\AdminOnlyCustomFieldWriteException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;

final readonly class CustomFieldWriteAccessService
{
    public function __construct(
        private CustomFieldRepositoryInterface $customFieldRepository,
    ) {}

    /**
     * Checks the raw submitted names, not typed values: the value factory drops nulls,
     * so a check on typed values would let a caller clear an admin-only field.
     *
     * @param list<string> $fieldNames
     *
     * @throws AdminOnlyCustomFieldWriteException When a named field is hidden from the caller
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function assertWritable(CustomFieldItemType $itemType, array $fieldNames, FieldAccess $access): void
    {
        if ($access === FieldAccess::Unrestricted || $fieldNames === []) {
            return;
        }

        foreach ($this->customFieldRepository->findByItemType($itemType) as $definition) {
            if (! $access->allows($definition) && \in_array($definition->base->name, $fieldNames, true)) {
                throw new AdminOnlyCustomFieldWriteException($definition->base->name, $itemType);
            }
        }
    }
}

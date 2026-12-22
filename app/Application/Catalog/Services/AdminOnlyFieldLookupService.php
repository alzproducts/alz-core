<?php

declare(strict_types=1);

namespace App\Application\Catalog\Services;

use App\Application\Contracts\Catalog\CustomFieldRepositoryInterface;
use App\Domain\Catalog\CustomFields\Enums\CustomFieldItemType;
use App\Domain\Catalog\CustomFields\ValueObjects\ConfiguredFieldDefinition;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;

final readonly class AdminOnlyFieldLookupService
{
    public function __construct(
        private CustomFieldRepositoryInterface $customFieldRepository,
    ) {}

    /**
     * @param list<string> $fieldNames
     *
     * @return string|null The first of `$fieldNames` with an admin-only definition of `$itemType`
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function firstAdminOnlyName(CustomFieldItemType $itemType, array $fieldNames): ?string
    {
        if ($fieldNames === []) {
            return null;
        }

        $adminOnlyNames = $this->adminOnlyNames($itemType);

        return \array_find($fieldNames, static fn(string $name): bool => \in_array($name, $adminOnlyNames, true));
    }

    /**
     * A name counts when any of its definitions is admin-only: a field recreated in ShopWired
     * leaves its old row behind, so one name can have both an admin-only and a public definition.
     *
     * @return list<string>
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function adminOnlyNames(CustomFieldItemType $itemType): array
    {
        return \array_values(\array_map(
            static fn(ConfiguredFieldDefinition $definition): string => $definition->base->name,
            \array_filter(
                $this->customFieldRepository->findByItemType($itemType),
                static fn(ConfiguredFieldDefinition $definition): bool => $definition->isAdminOnly(),
            ),
        ));
    }
}

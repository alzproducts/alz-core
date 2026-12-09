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

        $adminOnlyNames = \array_map(
            static fn(ConfiguredFieldDefinition $definition): string => $definition->base->name,
            \array_filter(
                $this->customFieldRepository->findByItemType($itemType),
                static fn(ConfiguredFieldDefinition $definition): bool => $definition->isAdminOnly(),
            ),
        );

        return \array_find($fieldNames, static fn(string $name): bool => \in_array($name, $adminOnlyNames, true));
    }
}

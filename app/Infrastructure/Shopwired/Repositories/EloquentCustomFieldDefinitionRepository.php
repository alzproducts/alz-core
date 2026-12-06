<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Repositories;

use App\Application\Contracts\Shopwired\CustomFieldDefinitionRepositoryInterface;
use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldDefinition;
use App\Infrastructure\Repositories\AbstractEloquentRepository;
use App\Infrastructure\Shopwired\Models\CustomFieldDefinitionModel;

/**
 * @extends AbstractEloquentRepository<CustomFieldDefinition>
 */
final class EloquentCustomFieldDefinitionRepository extends AbstractEloquentRepository implements CustomFieldDefinitionRepositoryInterface
{
    protected function getModelClass(): string
    {
        return CustomFieldDefinitionModel::class;
    }

    protected function getEntityIdentifier(object $entity): int
    {
        /** @var CustomFieldDefinition $entity */
        return $entity->shopwiredId;
    }

    /**
     * {@inheritDoc}
     *
     * @param CustomFieldDefinition $entity
     */
    protected function entityToAttributes(object $entity): array
    {
        return [
            'external_id' => $entity->shopwiredId,
            ...CustomFieldDefinitionModel::fromDomainAttributes($entity),
        ];
    }

    /**
     * {@inheritDoc}
     */
    protected function getUpsertKeys(): array
    {
        return ['external_id'];
    }
}

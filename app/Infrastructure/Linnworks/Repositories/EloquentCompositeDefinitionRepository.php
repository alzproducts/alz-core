<?php

declare(strict_types=1);

namespace App\Infrastructure\Linnworks\Repositories;

use App\Application\Contracts\Linnworks\CompositeDefinitionRepositoryInterface;
use App\Application\Linnworks\DTOs\CompositeDefinitionDTO;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Infrastructure\Linnworks\Models\CompositeDefinitionModel;
use App\Infrastructure\Repositories\AbstractEloquentRepository;

/**
 * @extends AbstractEloquentRepository<CompositeDefinitionDTO>
 */
final class EloquentCompositeDefinitionRepository extends AbstractEloquentRepository implements CompositeDefinitionRepositoryInterface
{
    /** @var class-string<CompositeDefinitionModel> */
    private const string MODEL_CLASS = CompositeDefinitionModel::class;

    private const array UPSERT_KEYS = ['pack_stock_item_id', 'component_stock_item_id'];

    private const array UPDATE_COLUMNS = ['quantity', 'updated_at'];

    private const int CHUNK = 500;

    /**
     * {@inheritDoc}
     *
     * @param non-empty-list<CompositeDefinitionDTO> $definitions
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function mirror(array $definitions): int
    {
        $rows = \array_map($this->entityToAttributes(...), $definitions);
        $keep = \array_fill_keys(\array_map($this->getEntityIdentifier(...), $definitions), true);

        // intentional: upsertMany, not saveManyBulk — its per-row fallback swallows failures, and a failed write must roll the whole mirror back.
        return $this->eloquentGateway->transact(function () use ($rows, $keep): int {
            foreach (\array_chunk($rows, self::CHUNK) as $chunk) {
                $this->eloquentGateway->upsertMany(self::MODEL_CLASS, $chunk, self::UPSERT_KEYS, self::UPDATE_COLUMNS);
            }

            return $this->deleteAllExcept($keep);
        });
    }

    /**
     * @param array<string, true> $keep definition identifiers
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function deleteAllExcept(array $keep): int
    {
        $staleIds = [];
        foreach (CompositeDefinitionModel::query()->get(['id', ...self::UPSERT_KEYS]) as $model) {
            if (!isset($keep[self::identifier($model->pack_stock_item_id, $model->component_stock_item_id)])) {
                $staleIds[] = $model->id;
            }
        }

        $deleted = 0;
        foreach (\array_chunk($staleIds, self::CHUNK) as $chunk) {
            $deleted += $this->eloquentGateway->deleteWhereIn(self::MODEL_CLASS, 'id', $chunk);
        }

        return $deleted;
    }

    protected function getModelClass(): string
    {
        return self::MODEL_CLASS;
    }

    protected function getEntityIdentifier(object $entity): string
    {
        /** @var CompositeDefinitionDTO $entity */
        return self::identifier($entity->packStockItemId->value, $entity->componentStockItemId->value);
    }

    /**
     * @param CompositeDefinitionDTO $entity
     *
     * @return array<string, mixed>
     */
    protected function entityToAttributes(object $entity): array
    {
        return [
            'pack_stock_item_id' => $entity->packStockItemId->value,
            'component_stock_item_id' => $entity->componentStockItemId->value,
            ...CompositeDefinitionModel::fromDomainAttributes($entity),
        ];
    }

    protected function getUpsertKeys(): array
    {
        return self::UPSERT_KEYS;
    }

    // intentional: lower-cased — Linnworks returns ids in either case and a uuid column reads back in lower case.
    private static function identifier(string $packId, string $componentId): string
    {
        return \mb_strtolower($packId . ':' . $componentId);
    }
}

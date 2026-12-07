<?php

declare(strict_types=1);

namespace App\Infrastructure\Linnworks\Repositories;

use App\Application\Contracts\Linnworks\OrderRelationRepositoryInterface;
use App\Application\Linnworks\DTOs\LinnworksOrderRelationDTO;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\Guid;
use App\Infrastructure\Linnworks\Models\LinnworksOrderModel;
use App\Infrastructure\Linnworks\Models\LinnworksOrderRelationModel;
use App\Infrastructure\Repositories\AbstractEloquentRepository;

/**
 * @extends AbstractEloquentRepository<LinnworksOrderRelationDTO>
 */
final class EloquentOrderRelationRepository extends AbstractEloquentRepository implements OrderRelationRepositoryInterface
{
    /** @var class-string<LinnworksOrderRelationModel> */
    private const string MODEL_CLASS = LinnworksOrderRelationModel::class;

    private const string UPSERT_KEY = 'linnworks_relation_id';

    private const int UPSERT_CHUNK = 500;

    private const string MERGE_LINK_TYPE = 'ORDER MERGE';

    private const array UPDATE_COLUMNS = ['parent_linnworks_order_id', 'child_linnworks_order_id', 'link_type', 'updated_at'];

    /**
     * {@inheritDoc}
     *
     * @param non-empty-list<LinnworksOrderRelationDTO> $relations
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function mirror(array $relations): int
    {
        $rows = \array_map($this->entityToAttributes(...), $relations);
        $relationIds = \array_map($this->getEntityIdentifier(...), $relations);

        // intentional: upsertMany, not saveManyBulk — its per-row fallback swallows failures, and a failed write must roll the whole mirror back.
        return $this->eloquentGateway->transact(function () use ($rows, $relationIds): int {
            foreach (\array_chunk($rows, self::UPSERT_CHUNK) as $chunk) {
                $this->eloquentGateway->upsertMany(self::MODEL_CLASS, $chunk, [self::UPSERT_KEY], self::UPDATE_COLUMNS);
            }

            return $this->reconcileDelete(self::UPSERT_KEY, $relationIds);
        });
    }

    /**
     * {@inheritDoc}
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function uncancelledMergeChildOrderIds(): array
    {
        /** @var list<string> $orderIds */
        $orderIds = $this->eloquentGateway->query(static fn(): array => LinnworksOrderModel::query()
            ->where('is_cancelled', false)
            ->whereIn('linnworks_order_id', LinnworksOrderRelationModel::query()
                ->where('link_type', self::MERGE_LINK_TYPE)
                ->select('child_linnworks_order_id'))
            ->pluck('linnworks_order_id')
            ->all());

        return \array_map(static fn(string $orderId): Guid => new Guid($orderId), $orderIds);
    }

    protected function getModelClass(): string
    {
        return self::MODEL_CLASS;
    }

    protected function getEntityIdentifier(object $entity): string
    {
        /** @var LinnworksOrderRelationDTO $entity */
        return $entity->relationId->value;
    }

    /**
     * @param LinnworksOrderRelationDTO $entity
     *
     * @return array<string, mixed>
     */
    protected function entityToAttributes(object $entity): array
    {
        return [
            self::UPSERT_KEY => $this->getEntityIdentifier($entity),
            ...LinnworksOrderRelationModel::fromDomainAttributes($entity),
        ];
    }

    protected function getUpsertKeys(): array
    {
        return [self::UPSERT_KEY];
    }
}

<?php

declare(strict_types=1);

namespace App\Infrastructure\Linnworks\Repositories;

use App\Application\Contracts\Linnworks\OrderReturnRepositoryInterface;
use App\Application\Linnworks\DTOs\LinnworksOrderReturnDTO;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Infrastructure\Linnworks\Models\LinnworksOrderReturnModel;
use App\Infrastructure\Repositories\AbstractEloquentRepository;

/**
 * Eloquent implementation of the Linnworks return store.
 *
 * @extends AbstractEloquentRepository<LinnworksOrderReturnDTO>
 */
final class EloquentOrderReturnRepository extends AbstractEloquentRepository implements OrderReturnRepositoryInterface
{
    /** @var class-string<LinnworksOrderReturnModel> */
    private const string MODEL_CLASS = LinnworksOrderReturnModel::class;

    private const string UPSERT_KEY = 'linnworks_return_id';

    private const int UPSERT_CHUNK = 500;

    private const array UPDATE_COLUMNS = [
        'linnworks_order_id', 'order_item_row_id', 'return_quantity', 'is_scrapped', 'scrap_quantity', 'exchange_quantity',
        'exchange_linnworks_order_id', 'linnworks_refund_row_id', 'is_actioned', 'actioned_date', 'return_date',
        'last_date', 'is_logically_deleted', 'updated_at',
    ];

    /**
     * {@inheritDoc}
     *
     * @param list<LinnworksOrderReturnDTO> $returns
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function upsertAll(array $returns): void
    {
        $rows = \array_map($this->entityToAttributes(...), $returns);

        // intentional: upsertMany, not saveManyBulk — its per-row fallback swallows failures, and a sync must fail loudly.
        $this->eloquentGateway->transact(function () use ($rows): void {
            foreach (\array_chunk($rows, self::UPSERT_CHUNK) as $chunk) {
                $this->eloquentGateway->upsertMany(self::MODEL_CLASS, $chunk, [self::UPSERT_KEY], self::UPDATE_COLUMNS);
            }
        });
    }

    /**
     * {@inheritDoc}
     *
     * @param list<int> $keepReturnIds
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function deleteAllExcept(array $keepReturnIds): int
    {
        return $this->reconcileDelete(self::UPSERT_KEY, $keepReturnIds);
    }

    protected function getModelClass(): string
    {
        return self::MODEL_CLASS;
    }

    protected function getEntityIdentifier(object $entity): int
    {
        /** @var LinnworksOrderReturnDTO $entity */
        return $entity->returnId;
    }

    /**
     * @param LinnworksOrderReturnDTO $entity
     *
     * @return array<string, mixed>
     */
    protected function entityToAttributes(object $entity): array
    {
        return [
            self::UPSERT_KEY => $this->getEntityIdentifier($entity),
            ...LinnworksOrderReturnModel::fromDomainAttributes($entity),
        ];
    }

    protected function getUpsertKeys(): array
    {
        return [self::UPSERT_KEY];
    }
}

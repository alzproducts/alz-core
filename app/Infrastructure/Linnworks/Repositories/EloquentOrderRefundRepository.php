<?php

declare(strict_types=1);

namespace App\Infrastructure\Linnworks\Repositories;

use App\Application\Contracts\Linnworks\OrderRefundRepositoryInterface;
use App\Application\Linnworks\DTOs\LinnworksOrderRefundDTO;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Infrastructure\Linnworks\Models\LinnworksOrderRefundModel;
use App\Infrastructure\Repositories\AbstractEloquentRepository;

/**
 * Eloquent implementation of the Linnworks refund store.
 *
 * @extends AbstractEloquentRepository<LinnworksOrderRefundDTO>
 */
final class EloquentOrderRefundRepository extends AbstractEloquentRepository implements OrderRefundRepositoryInterface
{
    /** @var class-string<LinnworksOrderRefundModel> */
    private const string MODEL_CLASS = LinnworksOrderRefundModel::class;

    private const string UPSERT_KEY = 'linnworks_refund_row_id';

    private const int UPSERT_CHUNK = 500;

    private const array UPDATE_COLUMNS = [
        'linnworks_refund_header_id', 'linnworks_order_id', 'order_item_row_id', 'order_item_return_id', 'amount',
        'create_date', 'action_date', 'refund_status', 'cancellation_quantity', 'is_shipping_refund',
        'is_additional_refund', 'is_actioned', 'is_header_actioned', 'updated_at',
    ];

    /**
     * {@inheritDoc}
     *
     * @param list<LinnworksOrderRefundDTO> $refunds
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function upsertAll(array $refunds): void
    {
        $rows = \array_map($this->entityToAttributes(...), $refunds);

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
     * @param list<string> $keepRefundRowIds
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function deleteAllExcept(array $keepRefundRowIds): int
    {
        return $this->reconcileDelete(self::UPSERT_KEY, $keepRefundRowIds);
    }

    protected function getModelClass(): string
    {
        return self::MODEL_CLASS;
    }

    protected function getEntityIdentifier(object $entity): string
    {
        /** @var LinnworksOrderRefundDTO $entity */
        return $entity->refundRowId->value;
    }

    /**
     * @param LinnworksOrderRefundDTO $entity
     *
     * @return array<string, mixed>
     */
    protected function entityToAttributes(object $entity): array
    {
        return [
            self::UPSERT_KEY => $this->getEntityIdentifier($entity),
            ...LinnworksOrderRefundModel::fromDomainAttributes($entity),
        ];
    }

    protected function getUpsertKeys(): array
    {
        return [self::UPSERT_KEY];
    }
}

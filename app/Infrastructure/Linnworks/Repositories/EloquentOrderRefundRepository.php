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

    private const string UPSERT_KEY = 'pk_refund_row_id';

    private const int UPSERT_CHUNK = 500;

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
        if ($refunds === []) {
            return;
        }

        $rows = \array_map($this->entityToAttributes(...), $refunds);
        // intentional: created_at is left out, so an update keeps the row's first-stored time.
        $update = [...\array_values(\array_diff(\array_keys($rows[0]), [self::UPSERT_KEY])), 'updated_at'];

        // intentional: upsertMany, not saveManyBulk — its per-row fallback swallows failures, and a sync must fail loudly.
        $this->eloquentGateway->transact(function () use ($rows, $update): void {
            foreach (\array_chunk($rows, self::UPSERT_CHUNK) as $chunk) {
                $this->eloquentGateway->upsertMany(self::MODEL_CLASS, $chunk, [self::UPSERT_KEY], $update);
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
        return $entity->pkRefundRowId;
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
